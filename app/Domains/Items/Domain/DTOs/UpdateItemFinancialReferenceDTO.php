<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\DTOs;

use App\Domains\Items\Domain\Enums\AccountNature;
use App\Domains\Items\Domain\Enums\ResultClassification;

final readonly class UpdateItemFinancialReferenceDTO
{
    public function __construct(
        public string $name,
        public bool $analytical,
        public ?AccountNature $nature = null,
        public ?ResultClassification $resultClassification = null,
        public bool $transitory = false,
        public bool $passThrough = false,
        public ?bool $active = null,
    ) {}
}
