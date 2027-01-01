<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Movements;

use Illuminate\Support\Facades\Validator;

final readonly class ReverseOperationData
{
    private function __construct(
        public string $reason,
        public string $submissionKey,
        public bool $acknowledged,
        public bool $withAdjustments,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            $values['reason'],
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            (bool) ($values['with_adjustments'] ?? false),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'with_adjustments' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'reason' => 'Explique o motivo do estorno, com ao menos 5 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ];
    }
}
