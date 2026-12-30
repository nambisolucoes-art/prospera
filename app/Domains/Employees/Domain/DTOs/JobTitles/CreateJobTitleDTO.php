<?php

declare(strict_types=1);

namespace App\Domains\Employees\Domain\DTOs\JobTitles;

final readonly class CreateJobTitleDTO
{
    public function __construct(
        public string $name,
        public bool $active,
    ) {}
}
