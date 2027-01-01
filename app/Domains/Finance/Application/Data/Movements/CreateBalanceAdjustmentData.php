<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Movements;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class CreateBalanceAdjustmentData
{
    private function __construct(
        public int $financialAccountId,
        public Money $countedBalance,
        public string $reason,
        public CarbonImmutable $effectiveOn,
        public ?string $documentNumber,
        public ?string $description,
        public string $submissionKey,
        public bool $acknowledged,
        public ?int $replacesId,
        public ?string $replaceReason,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            (int) $values['financial_account_id'],
            Money::of($values['counted_balance']),
            $values['reason'],
            CarbonImmutable::parse($values['effective_on']),
            $values['document_number'] ?? null,
            $values['description'] ?? null,
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            isset($values['replaces_id']) ? (int) $values['replaces_id'] : null,
            $values['replace_reason'] ?? null,
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'counted_balance' => ['required', 'string', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/D'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'document_number' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'replaces_id' => ['nullable', 'integer', 'min:1'],
            'replace_reason' => ['nullable', 'required_with:replaces_id', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'financial_account_id' => 'Selecione a conta.',
            'counted_balance' => 'Informe o saldo contado.',
            'reason' => 'Explique o motivo do ajuste, com ao menos 5 caracteres.',
            'effective_on' => 'Informe a data.',
            'document_number' => 'Use até 60 caracteres.',
            'description' => 'Use até 255 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
            'replace_reason' => 'Explique o motivo da correção, com ao menos 5 caracteres.',
        ];
    }
}
