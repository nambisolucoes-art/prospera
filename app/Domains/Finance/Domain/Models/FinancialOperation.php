<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\Enums\OperationKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cabeçalho imutável de um fato financeiro. Só PostFinancialOperationAction grava.
 *
 * @property int $id
 * @property int $account_id
 * @property int $company_id
 * @property OperationKind $kind
 * @property int $number
 * @property CarbonImmutable $effective_on
 * @property ?string $document_number
 * @property ?string $description
 * @property ?string $reason
 * @property ?int $reversal_of_id
 * @property int $user_id
 */
#[Fillable([
    'account_id', 'company_id', 'submission_id', 'kind', 'number', 'effective_on', 'document_number', 'description',
    'reason', 'reversal_of_id', 'replaces_operation_id', 'counted_balance', 'computed_balance', 'user_id', 'created_at',
])]
class FinancialOperation extends Model implements Auditable
{
    use AuditsChanges;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'kind' => OperationKind::class, 'effective_on' => 'immutable_date', 'created_at' => 'immutable_datetime',
        ];
    }

    public static function auditType(): string
    {
        return 'financial-operation';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'kind' => 'Tipo', 'number' => 'Número',
            'effective_on' => 'Data', 'document_number' => 'Documento', 'description' => 'Descrição',
            'reason' => 'Motivo', 'reversal_of_id' => 'Operação estornada', 'replaces_operation_id' => 'Substitui',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'submission_id' => 'Controle de repetição de envio.',
            'counted_balance' => 'Saldo não entra na auditoria.', 'computed_balance' => 'Saldo não entra na auditoria.',
            'user_id' => 'O registro de auditoria já identifica o autor.',
        ];
    }

    public function auditLabel(): string
    {
        return $this->kind->label().' '.$this->number;
    }

    public function isReversed(): bool
    {
        return self::query()->where('reversal_of_id', $this->id)->exists();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('reversal_of_id')->whereNotExists(fn ($reversal) => $reversal
            ->from('financial_operations as reversals')->whereColumn('reversals.reversal_of_id', 'financial_operations.id'));
    }
}
