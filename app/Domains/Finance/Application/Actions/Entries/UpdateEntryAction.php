<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Application\Data\Entries\UpdateEntryData;
use App\Domains\Finance\Application\Queries\FinancialPeriodQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\ChargeType;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Edição conforme a matriz do plano 005, seção 6.4. O que estiver preso por baixa não é lido da ficha. */
final readonly class UpdateEntryAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private FinancialPeriodQuery $period,
        private RegisterEntryAction $register,
        private ComposeEntryAction $compose,
        private ComposeBilledEntryAction $composeBilled,
        private StoreEntryAction $store,
        private SyncInstallmentsAction $syncInstallments,
    ) {}

    public function execute(UpdateEntryData $data, AccessNode $node, EntryDirection $direction, int $id): void
    {
        $this->authorize->execute($direction, 'update', $node);

        AuditLog::transaction(function () use ($data, $node, $direction, $id): void {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $entry = FinancialEntry::lockVersion($context->companyId, $direction, $id, $data->version);
            $entry->ensureActive();
            $input = $data->entry;
            $before = self::summary($entry->id);

            // Com parcela renegociada, itens e valores ficam como estavam. O resto do título segue editável.
            $deal = $entry->renegotiatedInto() !== null;
            // O faturamento quita a própria parcela. Sem baixa nas acrescentadas, o resto do título segue editável.
            $bill = $entry->origin === FinancialEntry::CARD_BILL;
            $closed = $this->period->lockOver($context, $entry->issued_on) !== null;
            // O período fechou com a ficha aberta: o que foi digitado além do vencimento não pode sumir em silêncio.
            if ($closed && ! $data->restricted) {
                $this->assertPeriodOpen->execute($context, $entry->issued_on, '_form');
            }
            if ($closed || $entry->origin === 'card_fee'
                || ($deal && ! $entry->hasOpenBalance())) {
                $entry->fill(['notes' => $input->notes]);
                $this->syncInstallments->dueDates($entry, $input->installments);
            } elseif ($deal || $entry->origin === FinancialEntry::RENEGOTIATED
                || ($bill ? $entry->hasMovedExtras() : $entry->hasSettledAmount())) {
                $entry->fill(['notes' => $input->notes, 'description' => $input->description, 'document_number' => $input->documentNumber]);
                $this->annotateItems($entry, $input->items);
                $this->syncInstallments->execute($entry, $input->installments, Money::of($entry->net_amount));
            } else {
                if (count($input->items) > 100) {
                    throw ValidationException::withMessages(['items' => EntryInput::messages()['items.max']]);
                }
                // A fatura já foi paga com estas datas, como em qualquer título com baixa.
                if ($bill && ! $input->issuedOn->isSameDay($entry->issued_on)) {
                    throw ValidationException::withMessages(['issued_on' => 'A emissão de um título faturado não pode mudar.']);
                }
                if ($bill && $input->competence !== $entry->competence) {
                    throw ValidationException::withMessages(['competence' => 'A competência de um título faturado não pode mudar.']);
                }
                $this->assertPeriodOpen->execute($context, $input->issuedOn, 'issued_on');
                if ($input->counterpartyId !== $entry->counterpartyId()) {
                    if ($entry->hasSettlementHistory() || $entry->hasRenegotiationHistory()) {
                        throw ValidationException::withMessages([
                            'counterparty_id' => 'Este lançamento já teve baixa ou renegociação. A contraparte não pode mudar.',
                        ]);
                    }
                    $this->register->ensureCounterparty($context, $direction, $input->counterpartyId, 'counterparty_id');
                }
                $this->register->ensureFreight($direction, $input);
                $composition = $bill ? $this->composeBilled->execute($context, $entry, $input)
                    : $this->compose->execute($context, $direction, $input, $entry);

                $kept = array_filter(array_map(static fn ($item): ?int => $item->id, $composition->items));
                $apportioned = DB::table('financial_settlement_apportionments')
                    ->join('financial_entry_items', 'financial_entry_items.id', '=', 'financial_settlement_apportionments.entry_item_id')
                    ->where('financial_entry_items.entry_id', $entry->id)->whereNotIn('financial_entry_items.id', $kept)
                    ->exists() || DB::table('financial_renegotiation_apportionments as part')
                    ->join('financial_entry_items as item', 'item.id', '=', 'part.entry_item_id')
                    ->where('item.entry_id', $entry->id)->whereNotIn('item.id', $kept)->exists();
                if ($apportioned) {
                    throw ValidationException::withMessages([
                        'items' => 'Um item com histórico de baixa ou renegociação não pode ser removido. Altere o item em vez de excluir.',
                    ]);
                }

                $linked = FinancialEntry::query()->where('related_entry_id', $entry->id)->whereNull('canceled_at')
                    ->lockForUpdate()->first();
                $separate = $input->separateFreight();
                $already = $entry->freight_treatment === 'separate';
                if ($linked !== null && ! $separate) {
                    $this->releaseFreight($context, $node, $linked, $input->freightEntryAction);
                    if ($linked->canceled_at === null) {
                        $linked->related_entry_id = null;
                        $linked->saveOrFail();
                    }
                }
                $entry->fill(RegisterEntryAction::header($direction, $input, $composition));
                $this->store->execute($entry, $composition);
                $this->syncInstallments->execute($entry, $input->installments, $composition->net);
                // Cancelada só a despesa de frete, a compra segue editável. Outra despesa nasce se for informada.
                if ($separate && $linked === null && ($input->freightEntry !== null || ! $already)) {
                    if ($input->freightEntry === null) {
                        throw ValidationException::withMessages(['freight_entry.supplier_id' => 'Selecione a transportadora.']);
                    }
                    $this->authorize->execute(EntryDirection::Payable, 'create', $node);
                    $this->register->freight($context, $input, $entry, null);
                }
            }

            $after = self::summary($entry->id);
            if (! $entry->isDirty() && $before === $after) {
                return;
            }
            $entry->version++;
            $entry->saveOrFail();
            $entry->bringToTop();
            if ($before !== $after) {
                AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'updated', $entry->auditLabel(), [
                    'content' => ['label' => 'Itens e parcelas', 'before' => $before, 'after' => $after],
                ], $entry->company_id);
            }
        });
    }

    /** Despesa ligada do frete: manter ou cancelar é escolha do operador, nunca automática. */
    public function releaseFreight(FinanceContext $context, AccessNode $node, FinancialEntry $linked, ?string $action): void
    {
        if ($action === null) {
            throw ValidationException::withMessages([
                'freight_entry_action' => 'Informe o que fazer com a despesa de frete '.$linked->number.'.',
            ]);
        }
        if ($action === 'cancel') {
            $this->authorize->execute(EntryDirection::Payable, 'cancel', $node);
            $this->assertPeriodOpen->execute($context, $linked->issued_on, 'freight_entry_action');
            $linked->ensureNotRenegotiated('freight_entry_action');
            if ($linked->hasSettledAmount()) {
                throw ValidationException::withMessages([
                    'freight_entry_action' => 'A despesa de frete '.$linked->number.' tem baixa. Estorne antes ou escolha manter.',
                ]);
            }
            $linked->cancel('Cancelada junto com a compra ligada.', (int) Auth::id());
            $linked->saveOrFail();
            $linked->bringToTop();
        }
    }

    /**
     * Complemento e vendedor não mudam valor nem classificação, e seguem editáveis depois da baixa.
     *
     * @param  array<int,array<string,mixed>>  $items
     */
    private function annotateItems(FinancialEntry $entry, array $items): void
    {
        $saved = DB::table('financial_entry_items')->where('entry_id', $entry->id)->get()->keyBy('id');
        $sellers = DB::table('employees')->where('company_id', $entry->company_id)->where('active', true)
            ->whereIn('id', array_filter(array_column($items, 'seller_id')))->pluck('id')->flip();
        foreach ($items as $index => $row) {
            $current = $saved->get((int) ($row['id'] ?? 0));
            abort_if($current === null, 404);
            if ($current->nature === EntryItem::CARD_BILL) {
                continue;
            }
            $seller = isset($row['seller_id']) ? (int) $row['seller_id'] : null;
            if ($seller !== null && $seller !== (int) $current->seller_id && ! $sellers->has($seller)) {
                throw ValidationException::withMessages(["items.{$index}.seller_id" => 'Selecione um colaborador ativo.']);
            }
            DB::table('financial_entry_items')->where('id', $current->id)
                ->update(['complement' => $row['complement'] ?? null, 'seller_id' => $seller]);
        }
    }

    /** Tudo o que a ficha grava fora do cabeçalho. Decide se houve mudança, e vai inteiro para a auditoria. */
    private static function summary(int $entryId): string
    {
        $money = static fn (mixed $value): string => Money::of($value)->formatted();
        $list = static fn (array $parts): string => implode(', ', array_filter($parts, static fn (?string $part): bool => $part !== null));
        $note = static fn (string $label, mixed $value): ?string => $value === null || $value === '' ? null : $label.' '.$value;
        $items = DB::table('financial_entry_items as item')->leftJoin('employees', 'employees.id', '=', 'item.seller_id')
            ->leftJoin('people', 'people.id', '=', 'employees.person_id')->where('item.entry_id', $entryId)
            ->orderBy('item.position')->get(['item.*', 'people.name as seller'])
            ->map(fn ($row): string => $list([
                $row->description.' '.(float) $row->quantity.' '.$row->unit_label.' x '.$money($row->unit_price).' = '.$money($row->net_amount),
                Money::of($row->discount_amount)->isZero() ? null : 'desconto '.$money($row->discount_amount),
                $note('item', $row->item_id), $note('plano', $row->plan_code), $note('plano do desconto', $row->discount_plan_code),
                $note('documento', $row->document_number), $note('complemento', $row->complement), $note('vendedor', $row->seller),
            ]));
        $centers = DB::table('financial_entry_lines as line')->join('financial_entry_items as item', 'item.id', '=', 'line.entry_item_id')
            ->where('line.entry_id', $entryId)->orderBy('item.position')->orderBy('line.type')->orderBy('line.center_code')
            ->get(['line.*'])->map(fn ($row): string => $list([
                ($row->center_code ?? 'sem centro').' '.$money($row->net_amount),
                $row->type === EntryLine::ITEM ? null : (ChargeType::tryFrom($row->type)?->parameter()->label() ?? $row->type),
                $note('plano', $row->plan_code),
            ]));
        $installments = DB::table('financial_installments as installment')
            ->leftJoin('payment_methods as method', 'method.id', '=', 'installment.payment_method_id')
            ->where('installment.entry_id', $entryId)->orderBy('installment.sequence')->get(['installment.*', 'method.name as method'])
            ->map(fn ($row): string => $list([
                $row->sequence.': '.date('d/m/Y', (int) strtotime((string) $row->due_on)).' '.$money($row->amount),
                $note('forma', $row->method), $note('documento', $row->document_number), $note('descrição', $row->description),
            ]));

        return 'Itens: '.$items->implode('; ').'. Centros: '.($centers->implode('; ') ?: 'nenhum').'. Parcelas: '
            .$installments->implode('; ').'.';
    }
}
