<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\Models;

use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Auditoria\Domain\Concerns\AuditsChanges;
use App\Domains\Auditoria\Domain\Contracts\Auditable;
use App\Domains\Itens\Domain\DTOs\CreateItemDTO;
use App\Domains\Itens\Domain\DTOs\UpdateItemDTO;
use App\Domains\Itens\Domain\ValueObjects\ItemSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $account_id
 * @property int $company_id
 * @property int $catalog_item_id
 * @property bool $active
 */
#[Fillable([
    'account_id', 'company_id', 'catalog_item_id', 'code', 'sale_price', 'reference_cost',
    'revenue', 'expense', 'controls_stock', 'active', 'revenue_plan_id', 'expense_plan_id',
])]
class CompanyItem extends Model implements Auditable
{
    use AuditsChanges;

    protected function casts(): array
    {
        return [
            'sale_price' => 'decimal:2', 'reference_cost' => 'decimal:2',
            'revenue' => 'boolean', 'expense' => 'boolean', 'controls_stock' => 'boolean', 'active' => 'boolean',
        ];
    }

    public static function auditType(): string
    {
        return 'company_item';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'catalog_item_id' => 'Item',
            'code' => 'Código', 'sale_price' => 'Preço de venda', 'reference_cost' => 'Custo de referência',
            'revenue' => 'Item de receita', 'expense' => 'Item de despesa', 'controls_stock' => 'Controla estoque',
            'active' => 'Situação', 'revenue_plan_id' => 'Plano de receita', 'expense_plan_id' => 'Plano de despesa',
        ];
    }

    public static function register(CreateItemDTO $data, int $accountId, int $companyId, int $catalogItemId): self
    {
        $item = new self(['account_id' => $accountId, 'company_id' => $companyId, 'catalog_item_id' => $catalogItemId]);
        $item->apply($data->settings);

        return $item;
    }

    public function revise(UpdateItemDTO $data): void
    {
        $this->apply($data->settings);
    }

    public function validateReferences(ItemSettings $settings): void
    {
        $expected = [
            'plan' => array_filter([$settings->revenuePlan, $settings->expensePlan]),
            'center' => array_values(array_unique([
                ...array_keys($settings->revenueAllocation), ...array_keys($settings->expenseAllocation),
            ])),
        ];

        $references = $this->companyRows('item_financial_references')
            ->where('analytical', true)
            ->whereIn('id', array_merge(...array_values($expected)))
            ->pluck('kind', 'id');

        foreach ($expected as $kind => $ids) {
            foreach ($ids as $id) {
                if ($references->get($id) !== $kind) {
                    throw ValidationException::withMessages([
                        'financial' => 'Selecione planos e centros de custo do tipo correto e desta empresa.',
                    ]);
                }
            }
        }
    }

    public function syncSettings(ItemSettings $settings): void
    {
        $this->syncAllocation('revenue', $settings->revenueAllocation, 'Rateio de receita');
        $this->syncAllocation('expense', $settings->expenseAllocation, 'Rateio de despesa');

        $query = $this->pivot('company_item_establishments');
        $before = (clone $query)->orderBy('establishment_id')->pluck('establishment_id')->map(intval(...))->all();
        $after = $settings->establishments;
        sort($after);

        if ($before === $after) {
            return;
        }

        $new = array_values(array_diff($after, $before));
        $available = $this->companyRows('establishments')->where('active', true)->whereIn('id', $new)->count();
        if ($available !== count($new)) {
            throw ValidationException::withMessages(['establishment_ids' => 'Escolha unidades ativas desta empresa.']);
        }

        (clone $query)->whereIn('establishment_id', array_diff($before, $after))->delete();
        if ($new !== []) {
            $query->insert(array_map(fn (int $id) => $this->pivotValues() + ['establishment_id' => $id], $new));
        }
        $this->recordAuditFieldChange('establishment_ids', $before, $after, 'Estabelecimentos habilitados');
    }

    private function apply(ItemSettings $settings): void
    {
        $this->fill([
            'code' => $settings->code,
            'sale_price' => $settings->salePrice,
            'reference_cost' => $settings->referenceCost,
            'revenue' => $settings->revenue,
            'expense' => $settings->expense,
            'controls_stock' => $settings->controlsStock,
            'active' => $settings->active,
            'revenue_plan_id' => $settings->revenuePlan,
            'expense_plan_id' => $settings->expensePlan,
        ]);
    }

    /** @param array<int,int> $after */
    private function syncAllocation(string $kind, array $after, string $label): void
    {
        $query = $this->pivot('company_item_allocations')->where('kind', $kind);
        $before = (clone $query)->orderBy('center_id')->pluck('basis_points', 'center_id')->map(intval(...))->all();

        if ($before === $after) {
            return;
        }

        $query->delete();
        if ($after !== []) {
            $query->insert(array_map(
                fn (int $id, int $points) => $this->pivotValues() + [
                    'kind' => $kind, 'center_id' => $id, 'basis_points' => $points,
                ],
                array_keys($after),
                array_values($after),
            ));
        }
        AuditLog::record(
            type: self::auditType(),
            id: $this->id,
            accountId: $this->account_id,
            event: 'updated',
            label: '#'.$this->id,
            changes: [$kind.'_allocation' => [
                'label' => $label,
                'before' => self::auditRates($before),
                'after' => self::auditRates($after),
            ]],
            companyId: $this->company_id,
        );
    }

    /**
     * @param  array<int,int>  $rates
     * @return list<string>
     */
    private static function auditRates(array $rates): array
    {
        return array_map(
            fn (int $id, int $points): string => 'Centro #'.$id.' ('.number_format($points / 100, 2, ',', '').'%)',
            array_keys($rates),
            array_values($rates),
        );
    }

    private function companyRows(string $table): Builder
    {
        return DB::table($table)->where('account_id', $this->account_id)->where('company_id', $this->company_id);
    }

    private function pivot(string $table): Builder
    {
        return $this->companyRows($table)->where('company_item_id', $this->id);
    }

    /** @return array{account_id:int,company_id:int,company_item_id:int} */
    private function pivotValues(): array
    {
        return ['account_id' => $this->account_id, 'company_id' => $this->company_id, 'company_item_id' => $this->id];
    }
}
