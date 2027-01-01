<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\ValueObjects;

use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;
use App\Domains\Items\Domain\Exceptions\ItemAccountingRequirementsNotMet;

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
                $errors[$kind.'_allocation'] = 'Informe o rateio por centro de custos de '.$label.'.';
            }
        }

        return $errors;
    }

    /** @return array<int,int> */
    public function revenueAllocation(): array
    {
        return $this->revenue ? CostCenterAllocation::fromPercentages($this->revenueRates, 'revenue_allocation')->points : [];
    }

    /** @return array<int,int> */
    public function expenseAllocation(): array
    {
        return $this->expense ? CostCenterAllocation::fromPercentages($this->expenseRates, 'expense_allocation')->points : [];
    }
}
