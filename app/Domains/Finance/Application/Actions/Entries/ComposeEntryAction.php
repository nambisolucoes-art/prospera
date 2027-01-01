<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Application\Queries\Entries\EntryClassificationsQuery;
use App\Domains\Finance\Domain\Enums\ChargeType;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Items\Domain\Models\Item;
use App\Domains\Items\Domain\ValueObjects\CostCenterAllocation;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Calcula e classifica os itens no servidor (planos 004, seções 6.1 a 6.4, e 005, seção 6.11). Interna: não grava.
 * Os valores calculados pela tela nunca são lidos.
 */
final readonly class ComposeEntryAction
{
    public const DISCOUNT_PARAMETER = 'Configure a classificação de descontos em Configurações > Financeiro antes de informar este valor.';

    public function __construct(private EntryClassificationsQuery $classifications) {}

    public function execute(
        FinanceContext $context,
        EntryDirection $direction,
        EntryInput $input,
        ?FinancialEntry $entry = null,
    ): EntryComposition {
        $accountId = $context->accountId;
        $side = $direction->itemSide();
        $errors = [];
        $existing = $entry === null ? collect() : DB::table('financial_entry_items')->where('entry_id', $entry->id)
            ->get()->keyBy('id');
        $previousCenters = $entry === null ? collect() : DB::table('financial_entry_lines')->where('entry_id', $entry->id)
            ->where('type', EntryLine::ITEM)->whereNotNull('center_id')->get(['entry_item_id', 'center_id'])
            ->groupBy('entry_item_id')->map(fn (Collection $rows): array => $rows->pluck('center_id')->all());

        $items = DB::table('items')->join('item_units', fn ($join) => $join->on('item_units.code', '=', 'items.unit')
            ->on('item_units.account_id', '=', 'items.account_id'))
            ->where('items.account_id', $accountId)->whereIn('items.id', array_column($input->items, 'item_id'))
            ->get(['items.*', 'item_units.abbreviation'])->keyBy('id');
        $ids = array_column($input->items, 'plan_id');
        foreach ($input->items as $row) {
            array_push($ids, ...array_column($row['allocation'] ?? [], 'center_id'));
        }
        $ids = [...$ids, ...$items->pluck($side.'_plan_id')->all(), ...$existing->pluck('plan_id')->all()];
        $references = $this->classifications->references(
            $accountId,
            array_values(array_map(intval(...), array_filter($ids))),
        );
        $sellers = DB::table('employees')->where('company_id', $context->companyId)
            ->whereIn('id', array_filter(array_column($input->items, 'seller_id')))->pluck('active', 'id');
        $requirements = Client::query()->findOrFail($accountId)->accountingRequirements($direction->module())->toArray();

        // Bruto de cada linha, arredondado uma única vez.
        $gross = [];
        foreach ($input->items as $index => $row) {
            try {
                $gross[$index] = Money::product($row['quantity'], $row['unit_price']);
            } catch (\InvalidArgumentException) {
                $gross[$index] = Money::zero();
                $errors["items.{$index}.unit_price"] = 'O valor está acima do limite.';
            }
            if ((float) $row['quantity'] <= 0) {
                $errors["items.{$index}.quantity"] = 'Informe uma quantidade maior que zero.';
            }
        }

        $discounts = [];
        if ($input->modes['discount'] === 'general') {
            if ($input->totals['discount']->cents > Money::sum($gross)->cents) {
                $errors['totals.discount'] = 'O desconto não pode passar do valor dos itens.';
            } else {
                $discounts = $input->totals['discount']->allocate(array_map(static fn (Money $value): int => $value->cents, $gross));
            }
        }
        foreach ($input->items as $index => $row) {
            $own = Money::of($row['discount'] ?? '0');
            if ($input->modes['discount'] === 'general' && ! $own->isZero()) {
                $errors["items.{$index}.discount"] = 'Informe o desconto no item ou no total, não nos dois.';
            }
            $discounts[$index] ??= $own;
            if ($discounts[$index]->cents > $gross[$index]->cents) {
                $errors["items.{$index}.discount"] ??= 'O desconto não pode passar do valor do item.';
            }
        }

        // Acréscimos só existem na despesa. Peso no bruto menos o desconto; sem base, usa o bruto; sem bruto, partes iguais.
        $weights = [];
        foreach ($gross as $index => $value) {
            $weights[$index] = max(0, $value->cents - $discounts[$index]->cents);
        }
        if (array_sum($weights) === 0) {
            $weights = array_map(static fn (Money $value): int => $value->cents, $gross);
        }
        $charges = ['freight' => [], 'other_costs' => [], 'other_expenses' => []];
        foreach (ChargeType::cases() as $type) {
            $applies = $direction === EntryDirection::Payable
                && ($type !== ChargeType::Freight || $input->freightTreatment === 'added');
            $general = $input->modes[$type->value] === 'general';
            $shares = $applies && $general ? $input->totals[$type->value]->allocate($weights) : [];
            foreach ($input->items as $index => $row) {
                if ($applies && $general && ! Money::of($row[$type->value] ?? '0')->isZero()) {
                    $errors["items.{$index}.{$type->value}"] = 'Informe este valor no total ou em cada item, não nos dois.';
                }
                $charges[$type->value][$index] = match (true) {
                    ! $applies => Money::zero(),
                    $general => $shares[$index],
                    default => Money::of($row[$type->value] ?? '0'),
                };
            }
        }
        $chargeParameters = [];
        foreach (ChargeType::cases() as $type) {
            if (! Money::sum($charges[$type->value])->isZero()) {
                $chargeParameters[$type->value] = $this->classifications->parameter($accountId, $type->parameter());
            }
        }
        $discountParameter = Money::sum($discounts)->isZero() ? null
            : $this->classifications->parameter($accountId, $direction->commercialDiscount());

        $composed = [];
        foreach ($input->items as $index => $row) {
            $prefix = "items.{$index}.";
            $previous = isset($row['id']) ? $existing->get((int) $row['id']) : null;
            abort_if(isset($row['id']) && $previous === null, 404);
            $item = $items->get((int) $row['item_id']);
            $sameItem = $previous !== null && (int) $previous->item_id === (int) $row['item_id'];
            if ($item === null || (! $sameItem && (! $item->active || ! $item->{$side}))) {
                $errors[$prefix.'item_id'] = 'Selecione um item ativo, habilitado para '
                    .($side === 'revenue' ? 'receita.' : 'despesa.');

                continue;
            }

            $planId = isset($row['plan_id']) ? (int) $row['plan_id'] : null;
            $plan = null;
            if ($planId !== null && $previous !== null && (int) $previous->plan_id === $planId) {
                $plan = new Classification($planId, $previous->plan_code, $previous->plan_name);
            } elseif ($planId !== null) {
                $reference = $references->get($planId);
                if ($reference === null || $reference->kind !== 'plan' || ! $reference->analytical || ! $reference->active
                    || $reference->pass_through || $reference->nature !== 'result'
                    || ! in_array($reference->result_classification, Item::CLASSIFICATIONS[$side], true)) {
                    $errors[$prefix.'plan_id'] = 'Selecione uma conta analítica ativa de '
                        .($side === 'revenue' ? 'Receita.' : 'Despesa ou Custo.');
                } else {
                    $plan = new Classification($planId, $reference->code, $reference->name);
                }
            } elseif ($requirements['plan_required']) {
                $errors[$prefix.'plan_id'] = 'Selecione o plano de contas.';
            }

            // Trocar uma classificação válida do cadastro pede permissão própria. Preencher vazio ou inativo, não.
            $accepted = array_map(intval(...), array_filter([
                $item->{$side.'_plan_id'}, $sameItem ? $previous->plan_id : null,
            ]));
            $valid = array_filter($accepted, static fn (int $id): bool => (bool) ($references->get($id)->active ?? false));
            if ($valid !== [] && ! in_array($planId, $accepted, true)) {
                $node = AccessNode::tenant($accountId);
                $allowed = $direction === EntryDirection::Receivable
                    ? Gate::allows('account.receivables.classify', $node) : Gate::allows('account.payables.classify', $node);
                if (! $allowed) {
                    $errors[$prefix.'plan_id'] = 'Seu cargo não permite trocar o plano de contas deste item.';
                }
            }

            $points = [];
            try {
                $points = CostCenterAllocation::fromPercentages(
                    array_values($row['allocation'] ?? []),
                    $prefix.'allocation',
                )->points;
            } catch (ValidationException $exception) {
                $errors[$prefix.'allocation'] = (string) $exception->validator->errors()->first();
            }
            $known = $previous === null ? [] : $previousCenters->get($previous->id, []);
            $centers = [];
            foreach (array_keys($points) as $centerId) {
                $center = $references->get($centerId);
                if ($center === null || $center->kind !== 'center' || ! $center->analytical
                    || (! $center->active && ! in_array($centerId, array_map(intval(...), $known), true))) {
                    $errors[$prefix.'allocation'] = 'Selecione centros de custos analíticos e ativos.';

                    continue;
                }
                $centers[$centerId] = new Classification($centerId, $center->code, $center->name);
            }
            if ($points === [] && $requirements['cost_center_required']) {
                $errors[$prefix.'allocation'] ??= 'Informe o rateio por centro de custos.';
            }

            $sellerId = isset($row['seller_id']) ? (int) $row['seller_id'] : null;
            if ($sellerId !== null && ! ($sellers->get($sellerId) ?? false)
                && ! ($sellers->has($sellerId) && (int) ($previous->seller_id ?? 0) === $sellerId)) {
                $errors[$prefix.'seller_id'] = 'Selecione um colaborador ativo.';
            }

            $discountPlan = null;
            if (! $discounts[$index]->isZero()) {
                $keeps = $previous !== null && $previous->discount_plan_id !== null
                    && $discounts[$index]->cents <= Money::of($previous->discount_amount)->cents;
                $discountPlan = $keeps
                    ? new Classification((int) $previous->discount_plan_id, $previous->discount_plan_code, $previous->discount_plan_name)
                    : $discountParameter['plan'] ?? null;
                if ($discountPlan === null) {
                    $field = $input->modes['discount'] === 'general' ? 'totals.discount' : $prefix.'discount';
                    $errors[$field] = self::DISCOUNT_PARAMETER;
                }
            }

            $base = $gross[$index]->minus($discounts[$index]);
            $lines = $this->lines(EntryLine::ITEM, $plan, $points, $centers, $base, $discounts[$index]);
            $sum = Money::zero();
            foreach (ChargeType::cases() as $type) {
                $amount = $charges[$type->value][$index];
                if ($amount->isZero()) {
                    continue;
                }
                $sum = $sum->plus($amount);
                $parameter = $chargeParameters[$type->value] ?? null;
                $own = $parameter['own'] ?? null;
                $chargeCenters = $own === null ? $centers : $this->classifications
                    ->references($accountId, array_keys($own->points))
                    ->map(fn ($center): Classification => new Classification((int) $center->id, $center->code, $center->name))->all();
                array_push($lines, ...$this->lines(
                    $type->value,
                    $parameter['plan'] ?? $plan,
                    $own->points ?? $points,
                    $chargeCenters,
                    $amount,
                    Money::zero(),
                ));
            }

            $composed[] = new EntryItem(
                id: $previous === null ? null : (int) $previous->id,
                itemId: (int) $item->id,
                description: filled($row['description'] ?? null) ? trim((string) $row['description']) : $item->description,
                unit: $sameItem ? $previous->unit : $item->unit,
                unitLabel: $sameItem ? $previous->unit_label : $item->abbreviation,
                documentNumber: $row['document_number'] ?? null,
                complement: $row['complement'] ?? null,
                sellerId: $sellerId,
                quantity: (string) $row['quantity'],
                unitPrice: (string) $row['unit_price'],
                gross: $gross[$index],
                discount: $discounts[$index],
                charges: $sum,
                net: $base->plus($sum),
                plan: $plan,
                discountPlan: $discountPlan,
                lines: $lines,
            );
        }

        $composition = new EntryComposition($composed);
        if ($errors === [] && ! $composition->net->isPositive()) {
            $errors['items'] = 'O valor líquido precisa ser maior que zero.';
        }
        if ($errors === [] && $composition->net->cents > Money::MAX_CENTS) {
            $errors['items'] = 'O valor total está acima do limite.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $composition;
    }

    /**
     * @param  array<int,int>  $points
     * @param  array<int,Classification>  $centers
     * @return list<EntryLine>
     */
    private function lines(
        string $type,
        ?Classification $plan,
        array $points,
        array $centers,
        Money $net,
        Money $discount,
    ): array {
        if ($points === []) {
            return [new EntryLine($type, $plan, null, 10000, $net, $discount)];
        }
        $nets = $net->allocate($points);
        $discounts = $discount->allocate($points);
        $lines = [];
        foreach ($points as $centerId => $basisPoints) {
            $lines[] = new EntryLine(
                $type,
                $plan,
                $centers[$centerId] ?? null,
                $basisPoints,
                $nets[$centerId],
                $discounts[$centerId],
            );
        }

        return $lines;
    }
}
