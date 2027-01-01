<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

use App\Domains\Finance\Domain\Enums\FinancialAccountNature;

final readonly class FinancialAccountTypeDTO
{
    public function __construct(
        public string $name,
        public FinancialAccountNature $nature,
        public bool $requiresBranch,
        public bool $requiresNumber,
    ) {}
}
