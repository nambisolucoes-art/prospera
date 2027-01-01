<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Settlements;

use Illuminate\Support\Facades\Validator;

final readonly class ReverseBatchData
{
    /** @param list<int> $operationIds */
    private function __construct(
        public array $operationIds,
        public string $reason,
        public string $submissionKey,
        public bool $acknowledged,
        public bool $withAdjustments,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'operations' => ['required', 'array', 'list', 'min:1', 'max:'.SettleBatchData::LIMIT],
            'operations.*' => ['required', 'integer', 'min:1', 'distinct'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'with_adjustments' => ['sometimes', 'boolean'],
        ], [
            'operations.required' => 'Marque ao menos uma baixa.',
            'operations.max' => 'Estorne até '.SettleBatchData::LIMIT.' baixas por vez.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            array_values(array_map(intval(...), $values['operations'])),
            $values['reason'],
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            (bool) ($values['with_adjustments'] ?? false),
        );
    }
}
