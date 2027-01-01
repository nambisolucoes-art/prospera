<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;
use App\Domains\Finance\Domain\Enums\CardModality;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $account_id
 * @property int $company_id
 * @property string $name
 * @property int $financial_account_id
 * @property int $settlement_account_id
 * @property int $debit_days
 * @property string $first_unit
 * @property int $first_count
 * @property string $next_unit
 * @property int $next_count
 * @property bool $fees_enabled
 * @property string $fixed_fee
 * @property ?int $supplier_id
 * @property ?int $fee_plan_id
 * @property ?int $fee_center_id
 * @property ?int $fee_item_id
 * @property ?int $fee_method_id
 * @property bool $active
 */
#[Fillable([
    'account_id', 'company_id', 'name', 'normalized_name', 'number', 'financial_account_id', 'settlement_account_id',
    'debit_days', 'first_unit', 'first_count', 'next_unit', 'next_count', 'fees_enabled', 'fixed_fee', 'supplier_id',
    'fee_plan_id', 'fee_center_id', 'fee_item_id', 'fee_method_id', 'active',
])]
class CardTerminal extends Model implements Auditable
{
    use AuditsChanges;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'fees_enabled' => 'boolean', 'fixed_fee' => 'decimal:2'];
    }

    public static function auditType(): string
    {
        return 'card-terminal';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'name' => 'Nome', 'number' => 'Código de identificação',
            'settlement_account_id' => 'Conta de depósito', 'debit_days' => 'Prazo do débito, em dias',
            'first_unit' => 'Unidade do primeiro repasse', 'first_count' => 'Prazo do primeiro repasse',
            'next_unit' => 'Unidade dos demais repasses', 'next_count' => 'Intervalo dos demais repasses',
            'fees_enabled' => 'Controla taxas', 'fixed_fee' => 'Taxa fixa por operação', 'supplier_id' => 'Operadora',
            'fee_plan_id' => 'Plano de contas da taxa', 'fee_center_id' => 'Centro de custos da taxa',
            'fee_item_id' => 'Item de despesa', 'fee_method_id' => 'Forma que quita a taxa', 'active' => 'Situação',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'normalized_name' => 'Derivado do nome, sem informação própria.',
            'financial_account_id' => 'Conta criada pelo sistema junto com a maquineta, com auditoria própria.',
        ];
    }

    public static function register(CardTerminalDTO $data, FinancialAccount $account): self
    {
        $terminal = new self([
            'account_id' => $account->account_id, 'company_id' => $account->company_id,
            'financial_account_id' => $account->id, 'settlement_account_id' => $data->settlementAccountId,
        ]);
        $terminal->revise($data);

        return $terminal;
    }

    public function revise(CardTerminalDTO $data): void
    {
        $this->fill([
            'name' => NormalizedName::display($data->name), 'normalized_name' => NormalizedName::key($data->name),
            'number' => $data->number, 'debit_days' => $data->debitDays, 'first_unit' => $data->firstUnit, 'first_count' => $data->firstCount,
            'next_unit' => $data->nextUnit, 'next_count' => $data->nextCount, 'fees_enabled' => $data->feesEnabled,
            'fixed_fee' => $data->feesEnabled ? $data->fixedFee->decimal() : '0.00',
            'supplier_id' => $data->supplierId, 'fee_plan_id' => $data->feePlanId, 'fee_center_id' => $data->feeCenterId,
            // Classificação pelo item, das maquinetas anteriores: a primeira gravação passa a usar o plano de contas.
            'fee_item_id' => null, 'fee_method_id' => null,
        ]);
    }

    /** @param list<array{modality:string,from:int,to:int,points:int}> $rates */
    public function syncRates(array $rates): void
    {
        $query = DB::table('card_terminal_rates')->where('terminal_id', $this->id);
        $before = array_values((clone $query)->orderBy('id')->get()->map(static fn (\stdClass $row): array => [
            'modality' => $row->modality, 'from' => (int) $row->installments_from, 'to' => (int) $row->installments_to,
            'points' => (int) $row->basis_points,
        ])->all());
        if ($before === $rates) {
            return;
        }

        $query->delete();
        DB::table('card_terminal_rates')->insert(array_map(fn (array $rate): array => [
            'terminal_id' => $this->id, 'account_id' => $this->account_id, 'company_id' => $this->company_id,
            'modality' => $rate['modality'], 'installments_from' => $rate['from'], 'installments_to' => $rate['to'],
            'basis_points' => $rate['points'],
        ], $rates));
        AuditLog::record(self::auditType(), $this->id, $this->account_id, 'updated', $this->name, [
            'rates' => ['label' => 'Taxas', 'before' => self::describe($before), 'after' => self::describe($rates)],
        ], $this->company_id);
    }

    /**
     * @param  list<array{modality:string,from:int,to:int,points:int}>  $rates
     * @return list<string>
     */
    private static function describe(array $rates): array
    {
        return array_map(static fn (array $rate): string => CardModality::from($rate['modality'])->label()
            .($rate['modality'] === CardModality::Installments->value ? " de {$rate['from']} a {$rate['to']}" : '')
            .': '.number_format($rate['points'] / 100, 2, ',', '').'%', $rates);
    }
}
