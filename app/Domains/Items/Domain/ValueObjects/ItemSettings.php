<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\ValueObjects;

use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;
use App\Domains\Items\Domain\Exceptions\ItemAccountingRequirementsNotMet;
use Illuminate\Validation\ValidationException;

final readonly class ItemSettings
{
    /**
     * @param  list<array{center_id: int|string, percent: int|string|float}>  $revenueRates
     * @param  list<array{center_id: int|string, percent: int|string|float}>  $expenseRates
     */
    private function __construct(
        public ?string $code,
        public string $salePrice,
        public string $referenceCost,
        public bool $revenue,
        public bool $expense,
        public bool $active,
        public ?int $revenuePlan,
        public ?int $expensePlan,
        private array $revenueRates,
        private array $expenseRates,
    ) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $revenue = (bool) $input['revenue'];
        $expense = (bool) $input['expense'];

        return new self(
            code: filled($input['code'] ?? null) ? trim((string) $input['code']) : null,
            salePrice: (string) $input['sale_price'],
            referenceCost: (string) $input['reference_cost'],
            revenue: $revenue,
            expense: $expense,
            active: (bool) $input['active'],
            revenuePlan: $revenue && isset($input['revenue_plan_id']) ? (int) $input['revenue_plan_id'] : null,
            expensePlan: $expense && isset($input['expense_plan_id']) ? (int) $input['expense_plan_id'] : null,
            revenueRates: $input['revenue_allocation'] ?? [],
            expenseRates: $input['expense_allocation'] ?? [],
        );
    }

    public function validateAccountingRequirements(AccountingRequirements $requirements): void
    {
        $errors = self::accountingRequirementErrors([
            'revenue' => $this->revenue,
            'revenue_plan_id' => $this->revenuePlan,
            'revenue_allocation' => $this->revenueRates,
            'expense' => $this->expense,
            'expense_plan_id' => $this->expensePlan,
            'expense_allocation' => $this->expenseRates,
        ], $requirements);

        if ($errors !== []) {
            throw ItemAccountingRequirementsNotMet::withMessages($errors);
        }
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,string>
     */
    public static function accountingRequirementErrors(array $input, AccountingRequirements $requirements): array
    {
        if (! $requirements->planRequired && ! $requirements->costCenterRequired) {
            return [];
        }

        $errors = [];
        foreach (['revenue' => 'receita', 'expense' => 'despesa'] as $kind => $label) {
            if (! in_array($input[$kind] ?? null, [true, 1, '1'], true)) {
                continue;
            }
            $plan = $input[$kind.'_plan_id'] ?? '';
            $rates = $input[$kind.'_allocation'] ?? [];
            if ($requirements->planRequired && $plan === '') {
                $errors[$kind.'_plan_id'] = 'Selecione o plano de contas de '.$label.'.';
            }
            if ($requirements->costCenterRequired && $rates === []) {
                $errors[$kind.'_allocation'] = 'Informe o rateio por centro de custo de '.$label.'.';
            }
        }

        return $errors;
    }

    /** @return array<int,int> */
    public function revenueAllocation(): array
    {
        return $this->revenue ? self::allocation($this->revenueRates, 'revenue_allocation') : [];
    }

    /** @return array<int,int> */
    public function expenseAllocation(): array
    {
        return $this->expense ? self::allocation($this->expenseRates, 'expense_allocation') : [];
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
