<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Models;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Items\Domain\DTOs\CreateItemDTO;
use App\Domains\Items\Domain\DTOs\UpdateItemDTO;
use App\Domains\Items\Domain\ValueObjects\ItemSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $account_id
 * @property string $description
 * @property bool $active
 */
#[Fillable([
    'account_id', 'description', 'unit', 'code', 'sale_price', 'reference_cost',
    'revenue', 'expense', 'active', 'revenue_plan_id', 'expense_plan_id',
])]
class Item extends Model implements Auditable
{
    use AuditsChanges;

    protected function casts(): array
    {
        return [
            'sale_price' => 'decimal:2', 'reference_cost' => 'decimal:2',
            'revenue' => 'boolean', 'expense' => 'boolean', 'active' => 'boolean',
        ];
    }

    public static function auditType(): string
    {
        return 'item';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'description' => 'Descrição', 'unit' => 'Unidade de medida',
            'code' => 'Código', 'sale_price' => 'Preço de venda', 'reference_cost' => 'Custo de referência',
            'revenue' => 'Item de receita', 'expense' => 'Item de despesa',
            'active' => 'Situação', 'revenue_plan_id' => 'Plano de receita', 'expense_plan_id' => 'Plano de despesa',
        ];
    }

    public function auditName(): string
    {
        return $this->description;
    }

    public static function register(CreateItemDTO $data, int $accountId): self
    {
        $item = new self(['account_id' => $accountId]);
        $data->settings->validateAccountingRequirements($data->requirements);
        $item->fill(['description' => $data->description, 'unit' => $data->unit]);
        $item->apply($data->settings);

        return $item;
    }

    public function revise(UpdateItemDTO $data): void
    {
        $data->settings->validateAccountingRequirements($data->requirements);
        $this->fill(['description' => $data->description, 'unit' => $data->unit]);
        $this->apply($data->settings);
    }

    private function validateReferences(ItemSettings $settings): void
    {
        $expected = [
            'plan' => array_filter([$settings->revenuePlan, $settings->expensePlan]),
            'center' => array_values(array_unique([
                ...array_keys($settings->revenueAllocation()), ...array_keys($settings->expenseAllocation()),
            ])),
        ];

        $references = $this->accountRows('item_financial_references')
            ->where('analytical', true)
            ->whereIn('id', array_merge(...array_values($expected)))
            ->pluck('kind', 'id');

        foreach ($expected as $kind => $ids) {
            foreach ($ids as $id) {
                if ($references->get($id) !== $kind) {
                    throw ValidationException::withMessages([
                        'financial' => 'Selecione planos e centros de custo analíticos da conta e do tipo correto.',
                    ]);
                }
            }
        }
    }

    public function syncSettings(ItemSettings $settings): void
    {
        $this->syncAllocation('revenue', $settings->revenueAllocation(), 'Rateio de receita');
        $this->syncAllocation('expense', $settings->expenseAllocation(), 'Rateio de despesa');
    }

    private function apply(ItemSettings $settings): void
    {
        $this->validateReferences($settings);
        $this->fill([
            'code' => $settings->code,
            'sale_price' => $settings->salePrice,
            'reference_cost' => $settings->referenceCost,
            'revenue' => $settings->revenue,
            'expense' => $settings->expense,
            'active' => $settings->active,
            'revenue_plan_id' => $settings->revenuePlan,
            'expense_plan_id' => $settings->expensePlan,
        ]);
    }

    /** @param array<int,int> $after */
    private function syncAllocation(string $kind, array $after, string $label): void
    {
        $query = $this->pivot('item_allocations')->where('kind', $kind);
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
            label: $this->auditName(),
            changes: [$kind.'_allocation' => [
                'label' => $label,
                'before' => self::auditRates($before),
                'after' => self::auditRates($after),
            ]],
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

    private function accountRows(string $table): Builder
    {
        return DB::table($table)->where('account_id', $this->account_id);
    }

    private function pivot(string $table): Builder
    {
        return $this->accountRows($table)->where('item_id', $this->id);
    }

    /** @return array{account_id:int,item_id:int} */
    private function pivotValues(): array
    {
        return ['account_id' => $this->account_id, 'item_id' => $this->id];
    }
}
