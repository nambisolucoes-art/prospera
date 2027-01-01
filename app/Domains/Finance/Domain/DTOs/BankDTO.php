<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\DTOs;

final readonly class BankDTO
{
    public function __construct(public string $name, public ?string $code) {}
}
