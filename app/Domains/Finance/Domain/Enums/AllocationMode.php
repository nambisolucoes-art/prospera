<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

enum AllocationMode: string
{
    case Inherit = 'inherit';
    case Own = 'own';
}
