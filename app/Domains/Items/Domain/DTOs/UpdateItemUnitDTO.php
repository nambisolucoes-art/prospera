<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\DTOs;

final readonly class UpdateItemUnitDTO
{
    public function __construct(public string $name, public string $abbreviation) {}
}
