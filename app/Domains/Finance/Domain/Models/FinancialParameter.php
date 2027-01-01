<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\Enums\AllocationMode;
use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Items\Domain\ValueObjects\CostCenterAllocation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $account_id
 * @property FinancialParameterKey $parameter
 * @property int $plan_id
 * @property AllocationMode $allocation_mode
 */
#[Fillable(['account_id', 'parameter', 'plan_id', 'allocation_mode'])]
class FinancialParameter extends Model implements Auditable
{
    use AuditsChanges;

    protected function casts(): array
    {
        return ['parameter' => FinancialParameterKey::class, 'allocation_mode' => AllocationMode::class];
    }

    public static function auditType(): string
    {
        return 'financial-parameter';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'parameter' => 'Parâmetro', 'plan_id' => 'Plano de contas',
            'allocation_mode' => 'Centro de custos',
        ];
    }

    public static function unauditedFields(): array
    {
        return [];
    }

    public function auditLabel(): string
    {
        return $this->parameter->label();
    }

    public static function register(int $accountId, FinancialParameterKey $key, int $planId, AllocationMode $mode): self
    {
        return new self([
            'account_id' => $accountId, 'parameter' => $key, 'plan_id' => $planId, 'allocation_mode' => $mode,
        ]);
    }

    public function revise(int $planId, AllocationMode $mode): void
    {
        $this->fill(['plan_id' => $planId, 'allocation_mode' => $mode]);
    }

    public function syncAllocation(CostCenterAllocation $allocation): void
    {
        $query = DB::table('financial_parameter_allocations')->where('financial_parameter_id', $this->id);
        $before = (clone $query)->orderBy('center_id')->pluck('basis_points', 'center_id')->map(intval(...))->all();
        if ($before === $allocation->points) {
            return;
        }

        $query->delete();
        $rows = [];
        foreach ($allocation->points as $centerId => $points) {
            $rows[] = [
                'account_id' => $this->account_id, 'financial_parameter_id' => $this->id,
                'center_id' => $centerId, 'basis_points' => $points,
            ];
        }
        DB::table('financial_parameter_allocations')->insert($rows);
        AuditLog::record(self::auditType(), $this->id, $this->account_id, 'updated', $this->auditLabel(), [
            'allocation' => [
                'label' => 'Rateio por centro de custos', 'before' => self::describeRates($before),
                'after' => self::describeRates($allocation->points),
            ],
        ]);
    }

    /**
     * @param  array<int,int>  $points
     * @return list<string>
     */
    private static function describeRates(array $points): array
    {
        $codes = DB::table('item_financial_references')->whereIn('id', array_keys($points))->pluck('code', 'id');

        return array_map(
            static fn (int $id, int $rate): string => $codes->get($id).' ('.number_format($rate / 100, 2, ',', '').'%)',
            array_keys($points),
            array_values($points),
        );
    }
}
