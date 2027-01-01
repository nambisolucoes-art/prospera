<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Support\Money;
use Carbon\CarbonImmutable;

/** Operação montada por uma Action e entregue à porta única do motor. */
final readonly class OperationDraft
{
    /** @param list<MovementDraft> $movements */
    public function __construct(
        public OperationKind $kind,
        public CarbonImmutable $effectiveOn,
        public array $movements,
        public ?string $documentNumber = null,
        public ?string $description = null,
        public ?string $reason = null,
        public ?int $reversalOfId = null,
        public ?int $replacesId = null,
        public ?Money $countedBalance = null,
        public ?Money $computedBalance = null,
        public ?int $submissionId = null,
        public bool $acknowledged = false,
        public string $dateField = 'effective_on',
    ) {}

    public function total(): Money
    {
        return Money::sum(array_map(static fn (MovementDraft $movement): Money => $movement->amount, $this->movements));
    }

    /** @return list<int> */
    public function accountIds(): array
    {
        $ids = array_values(array_unique(array_map(
            static fn (MovementDraft $movement): int => $movement->financialAccountId,
            $this->movements,
        )));
        sort($ids);

        return $ids;
    }
}
