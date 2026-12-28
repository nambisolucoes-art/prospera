<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\ValueObjects;

use Illuminate\Validation\ValidationException;

final readonly class ItemSettings
{
    /**
     * @param  array<int,int>  $revenueAllocation
     * @param  array<int,int>  $expenseAllocation
     * @param  list<int>  $establishments
     */
    private function __construct(
        public ?string $code,
        public string $salePrice,
        public string $referenceCost,
        public bool $revenue,
        public bool $expense,
        public bool $controlsStock,
        public bool $active,
        public ?int $revenuePlan,
        public ?int $expensePlan,
        public array $revenueAllocation,
        public array $expenseAllocation,
        public array $establishments,
    ) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $revenue = (bool) $input['revenue'];
        $expense = (bool) $input['expense'];
        $stock = (bool) $input['controls_stock'];

        return new self(
            code: filled($input['code'] ?? null) ? trim((string) $input['code']) : null,
            salePrice: (string) $input['sale_price'],
            referenceCost: (string) $input['reference_cost'],
            revenue: $revenue,
            expense: $expense,
            controlsStock: $stock,
            active: (bool) $input['active'],
            revenuePlan: $revenue && isset($input['revenue_plan_id']) ? (int) $input['revenue_plan_id'] : null,
            expensePlan: $expense && isset($input['expense_plan_id']) ? (int) $input['expense_plan_id'] : null,
            revenueAllocation: $revenue ? self::allocation($input['revenue_allocation'] ?? [], 'revenue_allocation') : [],
            expenseAllocation: $expense ? self::allocation($input['expense_allocation'] ?? [], 'expense_allocation') : [],
            establishments: $stock ? array_values(array_map('intval', $input['establishment_ids'] ?? [])) : [],
        );
    }

    /**
     * @param  list<array{center_id: int|string, percent: int|string|float}>  $rows
     * @return array<int,int>
     */
    private static function allocation(array $rows, string $field): array
    {
        $result = [];

        foreach ($rows as $row) {
            $id = (int) $row['center_id'];
            $parts = explode('.', (string) $row['percent'], 2);
            $points = (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');

            if (isset($result[$id])) {
                throw ValidationException::withMessages([$field => 'Cada centro de custo só pode aparecer uma vez.']);
            }

            $result[$id] = $points;
        }

        if ($result !== [] && array_sum($result) !== 10000) {
            throw ValidationException::withMessages([$field => 'O rateio deve totalizar 100%.']);
        }

        ksort($result);

        return $result;
    }
}
