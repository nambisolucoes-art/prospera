<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Domain\ValueObjects;

final readonly class AccountingRequirements
{
    private function __construct(
        public bool $planRequired,
        public bool $costCenterRequired,
    ) {}

    public static function from(bool $planRequired, bool $costCenterRequired): self
    {
        return new self($planRequired, $costCenterRequired);
    }

    /** @return array{plan_required: bool, cost_center_required: bool} */
    public function toArray(): array
    {
        return [
            'plan_required' => $this->planRequired,
            'cost_center_required' => $this->costCenterRequired,
        ];
    }
}
