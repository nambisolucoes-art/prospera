<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Crédito do cartão que o emissor depositou em conta, em vez de abater na fatura. */
final readonly class RefundCardCreditData
{
    private function __construct(
        public int $financialAccountId,
        public CarbonImmutable $effectiveOn,
        public Money $amount,
        public ?string $reference,
        public string $submissionKey,
        public bool $acknowledged,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', EntryInput::MONEY],
            'reference' => ['nullable', 'string', 'max:60'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
        ], [
            'financial_account_id' => 'Selecione a conta que recebeu.', 'effective_on' => 'Informe a data do depósito.',
            'amount' => 'Informe o valor.', 'reference' => 'Use até 60 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            (int) $values['financial_account_id'],
            CarbonImmutable::parse($values['effective_on']),
            Money::of($values['amount']),
            $values['reference'] ?? null,
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }
}
