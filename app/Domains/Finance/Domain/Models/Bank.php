<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\Contracts\CatalogUsage;
use App\Domains\Finance\Domain\DTOs\BankDTO;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Banco do catálogo da plataforma (sem conta) ou próprio da conta.
 *
 * @property int $id
 * @property ?int $account_id
 * @property ?string $code
 * @property string $name
 * @property bool $active
 */
#[Fillable(['account_id', 'code', 'ispb', 'name', 'short_name', 'source', 'source_status', 'last_seen_at', 'active'])]
class Bank extends Model implements Auditable
{
    use AuditsChanges;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_seen_at' => 'immutable_datetime'];
    }

    public static function auditType(): string
    {
        return 'bank';
    }

    public static function auditedFields(): array
    {
        return ['account_id' => 'Conta', 'code' => 'Código', 'name' => 'Nome', 'active' => 'Situação'];
    }

    public static function unauditedFields(): array
    {
        return [
            'ispb' => 'Identificação do catálogo oficial.', 'short_name' => 'Nome reduzido do catálogo oficial.',
            'source' => 'Origem técnica.', 'source_status' => 'Situação na fonte oficial.',
            'last_seen_at' => 'Última carga da fonte oficial.',
        ];
    }

    public static function register(BankDTO $data, int $accountId): self
    {
        $bank = new self(['account_id' => $accountId, 'source' => 'account']);
        $bank->revise($data);

        return $bank;
    }

    public function revise(BankDTO $data): void
    {
        $this->fill(['name' => NormalizedName::display($data->name), 'code' => $data->code]);
    }

    public function ensureRemovable(): void
    {
        foreach (app()->tagged('finance.catalog-usage') as $usage) {
            if ($usage instanceof CatalogUsage && $usage->usesBank((int) $this->account_id, $this->id)) {
                throw ValidationException::withMessages([
                    '_form' => 'Este banco está em uso em contas financeiras ou cheques. Inative em vez de excluir.',
                ]);
            }
        }
    }
}
