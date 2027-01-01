<?php

declare(strict_types=1);

namespace App\Domains\Organization\Domain\DTOs\Establishments;

final readonly class UpdateEstablishmentDTO
{
    /**
     * @param  array<string,string|null>|null  $address
     * @param  list<array{type: string, name: string, value: string, active: bool}>  $contacts
     */
    public function __construct(
        public string $name,
        public ?string $tradeName,
        public ?string $taxDocument,
        public ?string $stateRegistration,
        public ?string $municipalRegistration,
        public bool $isHeadquarters,
        public bool $active,
        public ?array $address,
        public array $contacts,
    ) {}
}
