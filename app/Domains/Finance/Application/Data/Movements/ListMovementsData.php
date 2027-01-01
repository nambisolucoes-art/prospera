<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Movements;

use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use Carbon\CarbonImmutable;

/** Filtros das movimentações. Sem nenhum, a lista traz tudo, com contas inativas e estornos. */
final readonly class ListMovementsData
{
    /** @param list<int> $accountIds Vazio traz todas as contas. */
    private function __construct(
        public string $search,
        public string $kind,
        public array $accountIds,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public bool $withInactive,
        public bool $withReversals,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $search = $input['search'] ?? '';
        $kind = $input['kind'] ?? '';
        $accounts = is_scalar($input['account'] ?? null) ? explode(',', (string) $input['account']) : [];
        $perPage = is_scalar($input['per_page'] ?? null) ? (int) $input['per_page'] : 25;

        return new self(
            is_string($search) ? mb_substr(trim($search), 0, 120) : '',
            in_array($kind, ['transfer', 'balance_entry'], true) ? $kind : '',
            array_values(array_unique(array_map(intval(...), array_filter($accounts, ctype_digit(...))))),
            StatementFilterData::date($input['from'] ?? null),
            StatementFilterData::date($input['to'] ?? null),
            ($input['inactive'] ?? '1') !== '0',
            ($input['reversals'] ?? '1') !== '0',
            in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 25,
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'kind' => $this->kind, 'account' => implode(',', $this->accountIds),
            'from' => $this->from?->toDateString() ?? '', 'to' => $this->to?->toDateString() ?? '',
            'inactive' => $this->withInactive ? '1' : '0', 'reversals' => $this->withReversals ? '1' : '0',
        ];
    }

    public function needle(): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%';
    }
}
