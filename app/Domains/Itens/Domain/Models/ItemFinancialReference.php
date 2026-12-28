<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\Models;

use App\Domains\Auditoria\Domain\Concerns\AuditsChanges;
use App\Domains\Auditoria\Domain\Contracts\Auditable;
use App\Domains\Itens\Domain\DTOs\CreateItemFinancialReferenceDTO;
use App\Domains\Itens\Domain\DTOs\UpdateItemFinancialReferenceDTO;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $account_id
 * @property int $company_id
 * @property bool $analytical
 */
#[Fillable(['account_id', 'company_id', 'kind', 'name', 'parent_id', 'analytical'])]
class ItemFinancialReference extends Model implements Auditable
{
    use AuditsChanges;

    protected function casts(): array
    {
        return ['analytical' => 'boolean'];
    }

    public static function auditType(): string
    {
        return 'item_financial_reference';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'kind' => 'Cadastro', 'name' => 'Descrição',
            'parent_id' => 'Registro superior', 'analytical' => 'Analítico',
        ];
    }

    public static function register(
        CreateItemFinancialReferenceDTO $data,
        int $accountId,
        int $companyId,
        FinancialReferenceKind $kind,
        ?self $parent,
    ): self {
        if ($parent?->analytical) {
            throw ValidationException::withMessages(['parent_id' => 'Somente grupos sintéticos recebem filhos.']);
        }

        return new self([
            'account_id' => $accountId, 'company_id' => $companyId, 'kind' => $kind->value,
            'name' => $data->name, 'parent_id' => $parent?->id, 'analytical' => $data->analytical,
        ]);
    }

    public function revise(UpdateItemFinancialReferenceDTO $data): void
    {
        if ($data->analytical && ! $this->analytical && $this->hasChildren()) {
            throw ValidationException::withMessages(['analytical' => 'Um grupo com filhos deve permanecer sintético.']);
        }

        if (! $data->analytical && $this->analytical && $this->isUsed()) {
            throw ValidationException::withMessages(['analytical' => 'Uma classificação em uso deve permanecer analítica.']);
        }

        $this->fill(['name' => $data->name, 'analytical' => $data->analytical]);
    }

    public function ensureRemovable(): void
    {
        if ($this->hasChildren() || $this->isUsed()) {
            throw ValidationException::withMessages(['_form' => 'Remova os vínculos e os filhos antes de excluir.']);
        }
    }

    private function hasChildren(): bool
    {
        return self::where('account_id', $this->account_id)->where('company_id', $this->company_id)
            ->where('parent_id', $this->id)->exists();
    }

    private function isUsed(): bool
    {
        $scope = ['account_id' => $this->account_id, 'company_id' => $this->company_id];

        return DB::table('company_items')->where($scope)->where(fn ($query) => $query
            ->where('revenue_plan_id', $this->id)->orWhere('expense_plan_id', $this->id))->exists()
            || DB::table('company_item_allocations')->where($scope)->where('center_id', $this->id)->exists();
    }
}
