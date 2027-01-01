<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\Contracts\CatalogUsage;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $account_id
 * @property string $name
 * @property FinancialAccountNature $nature
 * @property bool $requires_branch
 * @property bool $requires_number
 * @property ?string $technical_key
 * @property bool $active
 */
#[Fillable([
    'account_id', 'name', 'normalized_name', 'nature', 'requires_branch', 'requires_number', 'technical_key', 'active',
])]
class FinancialAccountType extends Model implements Auditable
{
    use AuditsChanges;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'nature' => FinancialAccountNature::class, 'requires_branch' => 'boolean',
            'requires_number' => 'boolean', 'active' => 'boolean',
        ];
    }

    public static function auditType(): string
    {
        return 'financial-account-type';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'name' => 'Nome', 'nature' => 'Natureza', 'requires_branch' => 'Exige agência',
            'requires_number' => 'Exige número da conta', 'active' => 'Situação',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'normalized_name' => 'Derivado do nome, sem informação própria.',
            'technical_key' => 'Chave dos tipos criados pelo sistema.',
        ];
    }

    public static function register(FinancialAccountTypeDTO $data, int $accountId, ?string $technicalKey = null): self
    {
        if ($technicalKey === null && ! in_array($data->nature, FinancialAccountNature::selectable(), true)) {
            throw ValidationException::withMessages(['nature' => 'Escolha a natureza do tipo de conta.']);
        }
        $type = new self(['account_id' => $accountId, 'technical_key' => $technicalKey]);
        $type->apply($data);

        return $type;
    }

    public function revise(FinancialAccountTypeDTO $data): void
    {
        $this->apply($data);
        if ($this->isDirty('nature') && ($this->technical_key !== null || $this->inUse())) {
            throw ValidationException::withMessages([
                'nature' => 'Já existem contas deste tipo. A natureza não pode mudar.',
            ]);
        }
    }

    public function ensureRemovable(): void
    {
        if ($this->technical_key !== null) {
            throw ValidationException::withMessages(['_form' => 'Este tipo é do sistema e não pode ser excluído.']);
        }
        if ($this->inUse()) {
            throw ValidationException::withMessages(['_form' => 'Este tipo está em uso. Inative em vez de excluir.']);
        }
    }

    public function ensureCanDeactivate(): void
    {
        if ($this->technical_key !== null) {
            throw ValidationException::withMessages(['_form' => 'Este tipo é do sistema e não pode ser inativado.']);
        }
    }

    private function inUse(): bool
    {
        foreach (app()->tagged('finance.catalog-usage') as $usage) {
            if ($usage instanceof CatalogUsage && $usage->usesAccountType($this->account_id, $this->id)) {
                return true;
            }
        }

        return false;
    }

    private function apply(FinancialAccountTypeDTO $data): void
    {
        $institutional = $data->nature === FinancialAccountNature::Institution;
        $this->fill([
            'name' => NormalizedName::display($data->name), 'normalized_name' => NormalizedName::key($data->name),
            'nature' => $data->nature, 'requires_branch' => $institutional && $data->requiresBranch,
            'requires_number' => $institutional && $data->requiresNumber,
        ]);
    }
}
