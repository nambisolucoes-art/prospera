<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Exceptions;

use Illuminate\Validation\ValidationException;

final class InvalidFinancialReference extends ValidationException {}
