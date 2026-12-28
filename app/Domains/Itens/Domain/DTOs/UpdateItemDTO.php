<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\DTOs;

use App\Domains\Itens\Domain\ValueObjects\ItemSettings;

final readonly class UpdateItemDTO
{
    public function __construct(
        public string $description,
        public string $unit,
        public ItemSettings $settings,
    ) {}
}
