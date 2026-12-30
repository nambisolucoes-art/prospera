<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Enums;

enum FinancialReferenceKind: string
{
    case Plan = 'plan';
    case Center = 'center';
}
