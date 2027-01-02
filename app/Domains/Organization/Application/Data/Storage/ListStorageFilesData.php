<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Data\Storage;

use App\Domains\Organization\Domain\Enums\StorageNature;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class ListStorageFilesData
{
    private function __construct(
        public string $search,
        public ?StorageNature $nature,
        public string $sort,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:120'],
            'nature' => ['nullable', Rule::enum(StorageNature::class)->except(StorageNature::Unregistered)],
            'sort' => ['nullable', 'in:recent,name'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ])->validate();

        return new self(
            trim((string) ($values['search'] ?? '')),
            StorageNature::tryFrom((string) ($values['nature'] ?? '')),
            (string) ($values['sort'] ?? ''),
            (int) ($values['per_page'] ?? 25),
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return ['search' => $this->search, 'nature' => (string) $this->nature?->value, 'sort' => $this->sort];
    }
}
