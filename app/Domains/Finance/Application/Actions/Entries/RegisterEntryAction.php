<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria o lançamento com itens e parcelas. Interna: cadastro manual, frete de outra empresa e cadastro com baixa passam
 * por aqui, dentro da transação de quem chama.
 */
final readonly class RegisterEntryAction
{
    public function __construct(
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private ComposeEntryAction $compose,
        private StoreEntryAction $store,
        private SyncInstallmentsAction $syncInstallments,
    ) {}

    /** @return array{entry:FinancialEntry,installments:array<string,int>} */
    public function execute(
        FinanceContext $context,
        EntryDirection $direction,
        EntryInput $input,
        ?int $submissionId = null,
    ): array {
        $this->assertPeriodOpen->execute($context, $input->issuedOn, 'issued_on');
        $this->ensureCounterparty($context, $direction, $input->counterpartyId, 'counterparty_id');
        $composition = $this->compose->execute($context, $direction, $input);
        $this->ensureFreight($direction, $input);
        if ($input->separateFreight() && $input->freightEntry === null) {
            throw ValidationException::withMessages(['freight_entry.supplier_id' => 'Selecione a transportadora.']);
        }

        $result = $this->insert($context, $direction, $input, $composition, $submissionId, 'manual', null);
        if ($input->separateFreight()) {
            $this->freight($context, $input, $result['entry'], $submissionId);
        }

        return $result;
    }

    /** Despesa da transportadora, ligada à compra, com fornecedor, item e vencimento próprios. */
    public function freight(FinanceContext $context, EntryInput $input, FinancialEntry $purchase, ?int $submissionId): void
    {
        $freight = $input->freightEntry;
        if ($freight === null) {
            return;
        }
        $direction = EntryDirection::Payable;
        $this->ensureCounterparty($context, $direction, $freight['supplier_id'], 'freight_entry.supplier_id');
        $item = DB::table('items')->where('account_id', $context->accountId)->find($freight['item_id']);
        $allocation = DB::table('item_allocations')->where('item_id', $freight['item_id'])->where('kind', 'expense')
            ->orderBy('center_id')->get()->map(fn ($row): array => [
                'center_id' => $row->center_id, 'percent' => Money::cents((int) $row->basis_points)->decimal(),
            ])->all();
        $derived = EntryInput::from([
            'counterparty_id' => $freight['supplier_id'], 'issued_on' => $input->issuedOn->toDateString(),
            'competence' => substr((string) $input->competence, 0, 4).'-'.substr((string) $input->competence, 4, 2),
            'document_number' => $input->documentNumber,
            'items' => [[
                'item_id' => $freight['item_id'], 'quantity' => '1', 'unit_price' => $freight['amount']->decimal(),
                'plan_id' => $item->expense_plan_id ?? null, 'allocation' => $allocation,
            ]],
            'installments' => [['due_on' => $freight['due_on'], 'amount' => $freight['amount']->decimal()]],
        ]);
        try {
            $composition = $this->compose->execute($context, $direction, $derived);
            $this->insert($context, $direction, $derived, $composition, $submissionId, 'freight', $purchase->id);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            throw ValidationException::withMessages(isset($errors['installments.0.due_on'])
                ? ['freight_entry.due_on' => $errors['installments.0.due_on']]
                : ['freight_entry.item_id' => array_values($errors)[0]]);
        }
    }

    public function ensureCounterparty(FinanceContext $context, EntryDirection $direction, int $id, string $field): void
    {
        $active = DB::table($direction->counterpartyTable())->where('company_id', $context->companyId)
            ->where('id', $id)->sharedLock()->value('active');
        if ($active === null) {
            throw ValidationException::withMessages([$field => 'Selecione um cadastro da empresa principal.']);
        }
        if (! $active) {
            throw ValidationException::withMessages([$field => 'Este cadastro está inativo.']);
        }
    }

    public function ensureFreight(EntryDirection $direction, EntryInput $input): void
    {
        if ($direction === EntryDirection::Receivable
            && ($input->freightMode !== 'none' || $input->freightTreatment !== null || $input->freightEntry !== null)) {
            throw ValidationException::withMessages(['freight_mode' => 'Frete só existe em contas a pagar.']);
        }
        if ($direction === EntryDirection::Payable && $input->freightMode !== 'none' && $input->freightTreatment === null) {
            throw ValidationException::withMessages(['freight_treatment' => 'Informe como o frete é cobrado.']);
        }
        if ($input->freightEntry !== null && ! $input->freightEntry['amount']->isPositive()) {
            throw ValidationException::withMessages(['freight_entry.amount' => 'Informe o valor do frete.']);
        }
    }

    /** @return array<string,mixed> Colunas do cabeçalho que vêm da ficha */
    public static function header(EntryDirection $direction, EntryInput $input, EntryComposition $composition): array
    {
        $payable = $direction === EntryDirection::Payable;
        $freight = $payable && $input->freightMode !== 'none';

        return [
            $direction->counterpartyColumn() => $input->counterpartyId, 'description' => $input->description, 'document_number' => $input->documentNumber,
            'issued_on' => $input->issuedOn->toDateString(), 'competence' => $input->competence,
            'gross_amount' => $composition->gross->decimal(), 'discount_amount' => $composition->discount->decimal(),
            'charges_amount' => $composition->charges->decimal(), 'net_amount' => $composition->net->decimal(),
            'charge_modes' => $input->modes, 'freight_mode' => $freight ? $input->freightMode : 'none',
            'freight_treatment' => $freight ? $input->freightTreatment : null,
            'freight_included' => $freight ? $input->freightIncluded?->decimal() : null, 'notes' => $input->notes,
        ];
    }

    /**
     * Lançamento de devolução: lado contrário, mesma contraparte do original e uma parcela na data em que ocorreu.
     *
     * @return array{entry:FinancialEntry,installments:array<string,int>}
     */
    public function refund(
        FinanceContext $context,
        FinancialEntry $original,
        EntryComposition $composition,
        CarbonImmutable $on,
        int $competence,
        string $scope,
        string $notes,
        int $submissionId,
        ?int $cardTransactionId = null,
    ): array {
        return $this->create($context, [
            'card_transaction_id' => $cardTransactionId,
            'direction' => $original->direction->opposite(), 'origin' => 'refund', 'submission_id' => $submissionId,
            'refund_of_entry_id' => $original->id, 'refund_scope' => $scope, 'customer_id' => $original->customer_id,
            'supplier_id' => $original->supplier_id,
            'description' => $original->description === null ? null : mb_substr('Devolução: '.$original->description, 0, 180),
            'document_number' => $original->document_number,
            'issued_on' => $on->toDateString(), 'competence' => $competence, 'notes' => $notes,
            'gross_amount' => $composition->gross->decimal(), 'discount_amount' => '0.00', 'charges_amount' => '0.00',
            'net_amount' => $composition->net->decimal(),
        ], $composition, [['due_on' => $on->toDateString(), 'amount' => $composition->net->decimal(), 'key' => 'refund']]);
    }

    /**
     * Título gerado por renegociação: mesma contraparte do original, com itens transportados e novos já compostos.
     *
     * @return array{entry:FinancialEntry,installments:array<string,int>}
     */
    public function renegotiated(
        FinanceContext $context,
        EntryDirection $direction,
        EntryInput $input,
        EntryComposition $composition,
        int $submissionId,
    ): array {
        return $this->insert($context, $direction, $input, $composition, $submissionId, FinancialEntry::RENEGOTIATED, null);
    }

    /** Taxa que a operadora descontou de um depósito. */
    public function cardFee(
        FinanceContext $context,
        int $supplierId,
        EntryComposition $composition,
        CarbonImmutable $on,
        ?string $reference,
        int $submissionId,
    ): FinancialEntry {
        $day = $on->toDateString();

        return $this->create($context, [
            'direction' => EntryDirection::Payable, 'origin' => 'card_fee', 'submission_id' => $submissionId,
            'supplier_id' => $supplierId, 'document_number' => $reference === null ? null : mb_substr($reference, 0, 60),
            'issued_on' => $day, 'competence' => (int) $on->format('Ym'), 'notes' => null,
            'gross_amount' => $composition->gross->decimal(), 'discount_amount' => '0.00', 'charges_amount' => '0.00',
            'net_amount' => $composition->net->decimal(),
        ], $composition, [['due_on' => $day, 'amount' => $composition->net->decimal(), 'key' => 'fee']])['entry'];
    }

    /** @return array{entry:FinancialEntry,installments:array<string,int>} */
    private function insert(
        FinanceContext $context,
        EntryDirection $direction,
        EntryInput $input,
        EntryComposition $composition,
        ?int $submissionId,
        string $origin,
        ?int $relatedEntryId,
    ): array {
        return $this->create($context, [
            'direction' => $direction, 'origin' => $origin, 'submission_id' => $submissionId,
            'related_entry_id' => $relatedEntryId, ...self::header($direction, $input, $composition),
        ], $composition, $input->installments);
    }

    /**
     * @param  array<string,mixed>  $header
     * @param  list<array<string,mixed>>  $installments
     * @return array{entry:FinancialEntry,installments:array<string,int>}
     */
    private function create(FinanceContext $context, array $header, EntryComposition $composition, array $installments): array
    {
        DB::table('financial_counters')->insertOrIgnore([
            'company_id' => $context->companyId, 'account_id' => $context->accountId,
        ]);
        $number = (int) DB::table('financial_counters')->where('company_id', $context->companyId)->lockForUpdate()
            ->value('last_entry') + 1;
        DB::table('financial_counters')->where('company_id', $context->companyId)->update(['last_entry' => $number]);

        $entry = new FinancialEntry([
            'account_id' => $context->accountId, 'company_id' => $context->companyId, 'number' => $number,
            'created_by' => Auth::id(), ...$header,
        ]);
        $entry->saveOrFail();
        $this->store->execute($entry, $composition);

        return [
            'entry' => $entry,
            'installments' => $this->syncInstallments->execute($entry, $installments, $composition->net),
        ];
    }
}
