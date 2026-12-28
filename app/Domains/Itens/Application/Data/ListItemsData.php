<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Data;

final readonly class ListItemsData
{
    private function __construct(
        public string $search,
        public string $status,
        public string $usage,
        public string $sort,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $search = $input['search'] ?? '';
        $status = $input['status'] ?? '';
        $usage = $input['usage'] ?? '';
        $sort = $input['sort'] ?? '';

        return new self(
            search: is_string($search) ? mb_substr(trim($search), 0, 120) : '',
            status: in_array($status, ['active', 'inactive'], true) ? $status : '',
            usage: in_array($usage, ['revenue', 'expense', 'controls_stock'], true) ? $usage : '',
            sort: in_array($sort, ['description-desc', 'code-asc', 'code-desc'], true) ? $sort : 'description-asc',
            perPage: match ((string) (is_scalar($input['per_page'] ?? null) ? $input['per_page'] : 25)) {
                '10' => 10,
                '50' => 50,
                '100' => 100,
                default => 25,
            },
        );
    }
}
