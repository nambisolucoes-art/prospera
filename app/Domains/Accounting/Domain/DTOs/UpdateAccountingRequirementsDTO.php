<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Domain\DTOs;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;

final readonly class UpdateAccountingRequirementsDTO
{
    public function __construct(
        public AccountingModule $module,
        public AccountingRequirements $requirements,
    ) {}
}
