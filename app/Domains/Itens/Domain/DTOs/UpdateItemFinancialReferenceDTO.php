<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\DTOs;

final readonly class UpdateItemFinancialReferenceDTO
{
    public function __construct(public string $name, public bool $analytical) {}
}
