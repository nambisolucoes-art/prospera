<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Settlements;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class CreateRefundData
{
    public const FULL = 'full';

    public const PARTIAL = 'partial';

    public const OWED = 'owed';

    /** Dinheiro que sai de caixa ou banco, cancelamento na operadora ou desconto dela em um depósito futuro. */
    public const DIRECT = 'direct';

    public const CANCEL = 'cancel';

    public const WITHHOLD = 'withhold';

    /**
     * @param  array<int,Money>  $installments  Parcela => valor abatido ou, com a dívida mantida, valor que reabre
     * @param  list<array<string,mixed>>  $payments
     */
    private function __construct(
        public string $outcome,
        public CarbonImmutable $effectiveOn,
        public int $competence,
        public string $reason,
        public Money $total,
        public array $installments,
        public array $payments,
        public int $version,
        public string $submissionKey,
        public bool $acknowledged,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'outcome' => ['required', 'in:full,partial,owed'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'competence' => ['nullable', Competence::RULE],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'total' => ['required', 'string', EntryInput::MONEY],
            'installments' => ['sometimes', 'array', 'max:120'],
            'installments.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'installments.*.amount' => ['required', 'string', EntryInput::MONEY],
            'payments' => ['required', 'array', 'min:1', 'max:50'],
            'payments.*.kind' => ['sometimes', 'in:direct,cancel,withhold,uncharge,credit'],
            'payments.*.payment_method_id' => ['exclude_if:payments.*.kind,cancel,withhold,uncharge,credit', 'required', 'integer', 'min:1'],
            'payments.*.financial_account_id' => ['exclude_if:payments.*.kind,cancel,withhold,uncharge,credit', 'required', 'integer', 'min:1'],
            'payments.*.sale_id' => ['required_if:payments.*.kind,cancel,withhold', 'nullable', 'integer', 'min:1'],
            'payments.*.receivables' => ['sometimes', 'array', 'max:24'],
            'payments.*.receivables.*.id' => ['required', 'integer', 'min:1'],
            'payments.*.receivables.*.amount' => ['required', 'string', EntryInput::MONEY],
            'payments.*.purchase_id' => ['required_if:payments.*.kind,uncharge,credit', 'nullable', 'integer', 'min:1'],
            'payments.*.charges' => ['sometimes', 'array', 'max:24'],
            'payments.*.charges.*.id' => ['required', 'integer', 'min:1'],
            'payments.*.charges.*.amount' => ['required', 'string', EntryInput::MONEY],
            'payments.*.amount' => ['required', 'string', EntryInput::MONEY],
            'payments.*.reference' => ['nullable', 'string', 'max:120'],
            'version' => ['required', 'integer', 'min:1'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
        ], [
            'outcome' => 'Informe o que aconteceu.',
            'effective_on' => 'Informe a data.',
            'competence' => 'Informe mês e ano.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'total' => 'Informe o valor devolvido.',
            'installments.*.id' => 'Recarregue a página e tente de novo.',
            'installments.*.amount' => 'Informe um valor válido.',
            'payments' => 'Informe ao menos uma forma.',
            'payments.*.payment_method_id' => 'Selecione a forma.',
            'payments.*.financial_account_id' => 'Selecione a conta financeira.',
            'payments.*.sale_id' => 'Selecione a venda no cartão.',
            'payments.*.receivables.*.amount' => 'Informe um valor válido.',
            'payments.*.purchase_id' => 'Selecione a compra no cartão.',
            'payments.*.charges.*.amount' => 'Informe um valor válido.',
            'payments.*.amount' => 'Informe o valor.',
            'payments.*.reference' => 'Use até 120 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();
        $installments = [];
        foreach ($values['installments'] ?? [] as $row) {
            $installments[(int) $row['id']] = Money::of($row['amount']);
        }

        return new self(
            $values['outcome'],
            CarbonImmutable::parse($values['effective_on']),
            Competence::parse($values['competence'] ?? substr($values['effective_on'], 0, 7)),
            $values['reason'],
            Money::of($values['total']),
            $installments,
            array_values(array_map(
                static fn (array $row): array => [...$row, 'kind' => $row['kind'] ?? self::DIRECT],
                $values['payments'],
            )),
            (int) $values['version'],
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }
}
