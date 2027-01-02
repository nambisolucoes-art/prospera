<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Support\Money;
use Carbon\CarbonImmutable;

/** Conteúdo da ficha, comum ao cadastro e à edição. Só formato: as regras de negócio ficam na composição. */
final readonly class EntryInput
{
    public const MONEY = 'regex:/^\d{1,12}(\.\d{1,2})?$/D';

    private const MODES = ['discount', 'freight', 'other_costs', 'other_expenses'];

    /**
     * @param  array<string,string>  $modes  Incidência de cada valor: geral ou por item
     * @param  array<string,Money>  $totals  Total informado quando a incidência é geral
     * @param  ?array{supplier_id:int,item_id:int,due_on:string,amount:Money}  $freightEntry
     * @param  array<int,array<string,mixed>>  $items
     * @param  list<array<string,mixed>>  $installments
     */
    private function __construct(
        public int $counterpartyId,
        public ?string $description,
        public ?string $documentNumber,
        public CarbonImmutable $issuedOn,
        public int $competence,
        public ?string $notes,
        public array $modes,
        public array $totals,
        public string $freightMode,
        public ?string $freightTreatment,
        public ?Money $freightIncluded,
        public ?array $freightEntry,
        public ?string $freightEntryAction,
        public array $items,
        public array $installments,
    ) {}

    /** @param array<string,mixed> $values Valores já validados */
    public static function from(array $values): self
    {
        $modes = [];
        $totals = [];
        foreach (self::MODES as $mode) {
            $modes[$mode] = ($values['modes'][$mode] ?? 'item') === 'general' ? 'general' : 'item';
            $totals[$mode] = Money::of($values['totals'][$mode] ?? '0');
        }
        $treatment = $values['freight_treatment'] ?? null;
        $freight = $values['freight_entry'] ?? null;

        return new self(
            (int) $values['counterparty_id'],
            $values['description'] ?? null,
            $values['document_number'] ?? null,
            CarbonImmutable::parse($values['issued_on']),
            Competence::parse($values['competence']),
            $values['notes'] ?? null,
            $modes,
            $totals,
            $values['freight_mode'] ?? 'none',
            $treatment,
            $treatment === 'included' ? Money::of($values['freight_included'] ?? '0') : null,
            $treatment === 'separate' && is_array($freight) ? [
                'supplier_id' => (int) $freight['supplier_id'], 'item_id' => (int) $freight['item_id'],
                'due_on' => $freight['due_on'], 'amount' => Money::of($freight['amount']),
            ] : null,
            $values['freight_entry_action'] ?? null,
            array_values($values['items']),
            array_values($values['installments']),
        );
    }

    /**
     * Só os itens acrescentados a um título de faturamento. A posição de cada um é mantida, porque identifica o erro.
     *
     * @param  array<int,array<string,mixed>>  $items
     */
    public function withItems(array $items): self
    {
        return clone ($this, ['items' => $items]);
    }

    /** Frete cobrado por outra empresa, que vira uma despesa ligada. */
    public function separateFreight(): bool
    {
        return $this->freightMode !== 'none' && $this->freightTreatment === 'separate';
    }

    /** @return array<string,list<string>> */
    public static function rules(): array
    {
        $money = ['nullable', 'string', self::MONEY];

        return [
            'counterparty_id' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:180'],
            'document_number' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'competence' => ['required', 'string', Competence::RULE],
            'notes' => ['nullable', 'string', 'max:2000'],
            'modes' => ['nullable', 'array'],
            'modes.*' => ['in:general,item'],
            'totals' => ['nullable', 'array'],
            'totals.*' => $money,
            'freight_mode' => ['nullable', 'in:none,issuer,recipient'],
            'freight_treatment' => ['nullable', 'in:added,separate,included'],
            'freight_included' => $money,
            'freight_entry' => ['nullable', 'array'],
            'freight_entry.supplier_id' => ['required_with:freight_entry', 'integer', 'min:1'],
            'freight_entry.item_id' => ['required_with:freight_entry', 'integer', 'min:1'],
            'freight_entry.due_on' => ['required_with:freight_entry', 'date_format:Y-m-d'],
            'freight_entry.amount' => ['required_with:freight_entry', 'string', self::MONEY],
            'freight_entry_action' => ['nullable', 'in:keep,cancel'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['nullable', 'integer', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'min:1'],
            'items.*.description' => ['nullable', 'string', 'max:180'],
            'items.*.document_number' => ['nullable', 'string', 'max:60'],
            'items.*.complement' => ['nullable', 'string', 'max:255'],
            'items.*.seller_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,6}(\.\d{1,4})?$/D'],
            'items.*.unit_price' => ['required', 'string', self::MONEY],
            'items.*.discount' => $money,
            'items.*.freight' => $money,
            'items.*.other_costs' => $money,
            'items.*.other_expenses' => $money,
            'items.*.plan_id' => ['nullable', 'integer', 'min:1'],
            'items.*.allocation' => ['nullable', 'array', 'max:100'],
            'items.*.allocation.*.center_id' => ['required', 'integer', 'min:1'],
            'items.*.allocation.*.percent' => ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/D'],
            'installments' => ['required', 'array', 'min:1', 'max:120'],
            'installments.*.id' => ['nullable', 'integer', 'min:1'],
            'installments.*.key' => ['nullable', 'string', 'max:40'],
            'installments.*.due_on' => ['required', 'date_format:Y-m-d'],
            'installments.*.amount' => ['required', 'string', self::MONEY],
            'installments.*.description' => ['nullable', 'string', 'max:255'],
            'installments.*.document_number' => ['nullable', 'string', 'max:60'],
            'installments.*.payment_method_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'counterparty_id' => 'Selecione a contraparte.',
            'description' => 'Use até 180 caracteres.',
            'document_number' => 'Use até 60 caracteres.',
            'issued_on' => 'Informe a data de emissão.',
            'competence' => 'Informe o mês e o ano da competência.',
            'notes' => 'Use até 2.000 caracteres.',
            'totals.*' => 'Informe um valor válido.',
            'freight_mode' => 'Selecione a modalidade do frete.',
            'freight_treatment' => 'Informe como o frete é cobrado.',
            'freight_included' => 'Informe o valor do frete.',
            'freight_entry.supplier_id' => 'Selecione a transportadora.',
            'freight_entry.item_id' => 'Selecione o item do frete.',
            'freight_entry.due_on' => 'Informe o vencimento do frete.',
            'freight_entry.amount' => 'Informe o valor do frete.',
            'items.required' => 'Inclua ao menos um item.',
            'items.max' => 'Use até 100 itens.',
            'items.*.item_id' => 'Selecione o item.',
            'items.*.description' => 'Use até 180 caracteres.',
            'items.*.document_number' => 'Use até 60 caracteres.',
            'items.*.complement' => 'Use até 255 caracteres.',
            'items.*.quantity' => 'Informe a quantidade, com até 4 casas decimais.',
            'items.*.unit_price' => 'Informe o valor.',
            'items.*.discount' => 'Informe um desconto válido.',
            'items.*.freight' => 'Informe um valor válido.',
            'items.*.other_costs' => 'Informe um valor válido.',
            'items.*.other_expenses' => 'Informe um valor válido.',
            'items.*.allocation' => 'Confira o rateio.',
            'items.*.allocation.*.percent' => 'Informe um percentual com até duas casas decimais.',
            'installments.required' => 'Inclua ao menos uma parcela.',
            'installments.max' => 'Use até 120 parcelas.',
            'installments.*.due_on' => 'Informe o vencimento.',
            'installments.*.amount' => 'Informe o valor da parcela.',
            'installments.*.description' => 'Use até 255 caracteres.',
            'installments.*.document_number' => 'Use até 60 caracteres.',
        ];
    }
}
