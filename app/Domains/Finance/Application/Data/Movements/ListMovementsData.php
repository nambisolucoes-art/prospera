<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Movements;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use Carbon\CarbonImmutable;

final readonly class ListMovementsData
{
    private function __construct(
        public string $search,
        public string $kind,
        public ?int $financialAccountId,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $search = $input['search'] ?? '';
        $kind = $input['kind'] ?? '';
        $perPage = is_scalar($input['per_page'] ?? null) ? (int) $input['per_page'] : 25;

        return new self(
            is_string($search) ? mb_substr(trim($search), 0, 120) : '',
            in_array($kind, ['transfer', 'opening_balance', 'adjustment'], true) ? $kind : '',
            is_numeric($input['account'] ?? null) ? (int) $input['account'] : null,
            StatementFilterData::date($input['from'] ?? null),
            StatementFilterData::date($input['to'] ?? null),
            in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 25,
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'kind' => $this->kind, 'account' => (string) ($this->financialAccountId ?? ''),
            'from' => $this->from?->toDateString() ?? '', 'to' => $this->to?->toDateString() ?? '',
        ];
    }

    public function needle(): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%';
    }
}
