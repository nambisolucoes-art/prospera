<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\DTOs;

use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;
use App\Domains\Items\Domain\ValueObjects\ItemSettings;

final readonly class UpdateItemDTO
{
    public function __construct(
        public string $description,
        public string $unit,
        public ItemSettings $settings,
        public AccountingRequirements $requirements,
    ) {}
}
