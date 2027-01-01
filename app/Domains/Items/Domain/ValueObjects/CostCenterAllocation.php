<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\ValueObjects;

use App\Support\Money;
use Illuminate\Validation\ValidationException;

/** Rateio por centro de custos em pontos-base. Ou está vazio, ou soma exatamente 100%. */
final readonly class CostCenterAllocation
{
    /** @param array<int,int> $points Centro => pontos-base, em ordem de centro. */
    private function __construct(public array $points) {}

    /** @param list<array{center_id: int|string, percent: int|string|float}> $rows */
    public static function fromPercentages(array $rows, string $field): self
    {
        $points = [];

        foreach ($rows as $row) {
            $id = (int) $row['center_id'];
            $parts = explode('.', (string) $row['percent'], 2);

            if (isset($points[$id])) {
                throw ValidationException::withMessages([$field => 'Cada centro de custos só pode aparecer uma vez.']);
            }

            $points[$id] = (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
        }

        if ($points !== [] && array_sum($points) !== 10000) {
            throw ValidationException::withMessages([$field => 'O rateio deve totalizar 100%.']);
        }

        ksort($points);

        return new self($points);
    }

    /** @param array<int,int> $points */
    public static function restore(array $points): self
    {
        return new self($points);
    }

    public function isEmpty(): bool
    {
        return $this->points === [];
    }

    /** @return array<int,Money> */
    public function distribute(Money $amount): array
    {
        return $amount->allocate($this->points);
    }
}
