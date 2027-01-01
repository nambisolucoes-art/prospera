<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Movements;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Crédito ou débito direto em uma conta, sem a outra ponta. */
final readonly class CreateBalanceEntryData
{
    private function __construct(
        public int $financialAccountId,
        public Money $amount,
        public CarbonImmutable $effectiveOn,
        public string $documentNumber,
        public string $description,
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
            $values['direction'] === 'debit' ? Money::of($values['amount'])->negated() : Money::of($values['amount']),
            CarbonImmutable::parse($values['effective_on']),
            $values['document_number'],
            $values['description'],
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
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/D', 'not_regex:/^[0.]+$/D'],
            'direction' => ['required', 'in:credit,debit'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'document_number' => ['required', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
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
            'amount' => 'Informe o valor.',
            'direction' => 'Selecione crédito ou débito.',
            'effective_on' => 'Informe a data.',
            'document_number.required' => 'Informe o número do documento.',
            'document_number' => 'Use até 60 caracteres.',
            'description.required' => 'Informe a descrição.',
            'description' => 'Use até 255 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
            'replace_reason' => 'Explique o motivo da correção, com ao menos 5 caracteres.',
        ];
    }
}
