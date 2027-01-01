<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Bloqueio financeiro por data. Imutável: vale a linha mais recente, e reabrir é uma linha nova. */
#[Fillable(['account_id', 'company_id', 'locked_through', 'reason', 'user_id', 'created_at'])]
class FinancialPeriodLock extends Model implements Auditable
{
    use AuditsChanges;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['locked_through' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    public static function auditType(): string
    {
        return 'financial-period-lock';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'locked_through' => 'Bloqueado até', 'reason' => 'Motivo',
        ];
    }

    public static function unauditedFields(): array
    {
        return ['user_id' => 'O registro de auditoria já identifica o autor.'];
    }

    public function auditLabel(): string
    {
        return 'Bloqueio financeiro';
    }
}
