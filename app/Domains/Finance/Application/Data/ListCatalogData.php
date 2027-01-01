<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data;

/** Filtros comuns às listagens de cadastros financeiros. Valor desconhecido volta ao padrão. */
final readonly class ListCatalogData
{
    private function __construct(public string $search, public string $status, public int $perPage) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $search = $input['search'] ?? '';
        $status = $input['status'] ?? '';
        $perPage = is_scalar($input['per_page'] ?? null) ? (int) $input['per_page'] : 25;

        return new self(
            is_string($search) ? mb_substr(trim($search), 0, 120) : '',
            in_array($status, ['active', 'inactive'], true) ? $status : '',
            in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 25,
        );
    }

    /** @return array{search:string,status:string} */
    public function filters(): array
    {
        return ['search' => $this->search, 'status' => $this->status];
    }

    public function needle(): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%';
    }
}
