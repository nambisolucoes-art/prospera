<?php

declare(strict_types=1);

namespace App\Domains\People\Domain\DTOs\People;

final readonly class UpdatePersonDTO
{
    /**
     * @param  array<string,string|null>|null  $address
     * @param  list<array{type: string, name: string, value: string, active: bool}>  $contacts
     */
    public function __construct(
        public string $name,
        public string $personType,
        public ?string $document,
        public ?string $tradeName,
        public ?string $stateRegistration,
        public ?string $municipalRegistration,
        public ?string $contactName,
        public ?string $website,
        public ?array $address,
        public array $contacts,
    ) {}
}
