<?php

declare(strict_types=1);

namespace App\Domains\Institutional\Domain\DTOs\Profile;

final readonly class UpdateProfileSectionDTO
{
    /** @param array<string,mixed>|null $value */
    public function __construct(
        public string $mode,
        public ?array $value = null,
    ) {}
}
