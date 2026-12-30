<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\DTOs;

final readonly class UpdateItemFinancialReferenceDTO
{
    public function __construct(public string $name, public bool $analytical) {}
}
