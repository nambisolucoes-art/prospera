<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Items\Domain\Contracts\ClassificationUsage;
use App\Domains\Items\Domain\DTOs\CreateItemFinancialReferenceDTO;
use App\Domains\Items\Domain\DTOs\UpdateItemFinancialReferenceDTO;
use App\Domains\Items\Domain\Enums\AccountNature;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Enums\ResultClassification;
use App\Domains\Items\Domain\Exceptions\InvalidFinancialReference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property int $account_id
 * @property bool $analytical
 * @property bool $protected_root
 * @property bool $active
 * @property ?int $parent_id
 * @property string $kind
 * @property string $code
 * @property int $level
 * @property ?AccountNature $nature
 * @property ?ResultClassification $result_classification
 * @property ?string $purpose
 */
#[Fillable([
    'account_id', 'kind', 'name', 'parent_id', 'analytical', 'code', 'level',
    'nature', 'result_classification', 'active', 'transitory', 'pass_through',
])]
class ItemFinancialReference extends Model implements Auditable
{
    use AuditsChanges;

    protected function casts(): array
    {
        return [
            'analytical' => 'boolean', 'level' => 'integer', 'active' => 'boolean',
            'transitory' => 'boolean', 'pass_through' => 'boolean', 'protected_root' => 'boolean',
            'nature' => AccountNature::class, 'result_classification' => ResultClassification::class,
        ];
    }

    public static function auditType(): string
    {
        return 'financial_reference';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'kind' => 'Cadastro', 'name' => 'Descrição',
            'parent_id' => 'Registro superior', 'analytical' => 'Analítico',
            'code' => 'Código', 'level' => 'Nível', 'nature' => 'Natureza',
            'result_classification' => 'Classificação de resultado', 'active' => 'Situação',
            'transitory' => 'Transitória', 'pass_through' => 'Repasse', 'protected_root' => 'Raiz do modelo padrão', 'purpose' => 'Finalidade técnica',
        ];
    }

    public static function register(
        CreateItemFinancialReferenceDTO $data,
        int $accountId,
        FinancialReferenceKind $kind,
        ?self $parent,
        string $code,
        bool $standardPlan = false,
    ): self {
        $record = new self(['account_id' => $accountId, 'kind' => $kind->value]);
        self::ensureRootAllowed($parent, $standardPlan);
        $record->place($parent, $code);
        $record->apply($data, $parent);

        return $record;
    }

    public function revise(
        UpdateItemFinancialReferenceDTO $data,
        ?self $parent,
        string $code,
        bool $standardPlan = false,
    ): void {
        if ($this->protected_root) {
            $this->ensureProtectedRootUnchanged($data, $parent, $code);
        } elseif ($this->parent_id !== null) {
            self::ensureRootAllowed($parent, $standardPlan);
        }

        if ($data->analytical && ! $this->analytical && $this->children()->exists()) {
            throw InvalidFinancialReference::withMessages([
                'analytical' => 'Um grupo com filhos deve permanecer sintético.',
            ]);
        }

        $nature = $data->nature ?? $parent?->nature;
        if ($this->analytical && $this->isUsed()) {
            if (! $data->analytical) {
                throw InvalidFinancialReference::withMessages([
                    'analytical' => 'Uma classificação em uso deve permanecer analítica.',
                ]);
            }
            if ($this->nature !== null && ($this->nature !== $nature
                || $this->result_classification !== ($parent->result_classification ?? $data->resultClassification))) {
                throw InvalidFinancialReference::withMessages([
                    ($this->nature !== $nature ? 'nature' : 'result_classification') => 'Esta conta está em uso em itens ou no financeiro. A natureza e a classificação não podem mudar.',
                ]);
            }
        }

        $this->place($parent, $code);
        $this->apply($data, $parent);
        if ($this->isDirty('active') && ! $this->active) {
            $this->ensureCanDeactivate();
        }
    }

    private static function ensureRootAllowed(?self $parent, bool $standardPlan): void
    {
        if ($parent === null && $standardPlan) {
            throw InvalidFinancialReference::withMessages([
                'code' => 'Use um código abaixo de uma das quatro raízes do plano padrão.',
            ]);
        }
    }

    private function ensureProtectedRootUnchanged(UpdateItemFinancialReferenceDTO $data, ?self $parent, string $code): void
    {
        foreach ([
            'parent_id' => $parent !== null, 'code' => $code !== $this->code, 'analytical' => $data->analytical,
            'nature' => $data->nature !== null && $data->nature !== $this->nature, 'result_classification' => $data->resultClassification !== null,
        ] as $field => $changed) {
            if ($changed) {
                throw InvalidFinancialReference::withMessages([$field => 'A estrutura da raiz do modelo é protegida.']);
            }
        }
    }

    /** Finalidade técnica gravada pelo modelo. O código da conta nunca decide comportamento. */
    public function assignPurpose(string $purpose): void
    {
        $this->purpose = $purpose;
    }

    public function protectTemplateRoot(): void
    {
        $this->protected_root = true;
    }

    public function reviseFromAncestor(self $ancestor, string $oldCode, int $oldLevel): void
    {
        if ($this->nature !== null && $ancestor->nature !== null) {
            $nature = $ancestor->nature;
            $result = $nature === AccountNature::Result
                ? ($ancestor->result_classification ?? $this->result_classification) : null;
            $natureChanges = $nature !== $this->nature;
            $resultChanges = $result !== $this->result_classification;

            if ($this->analytical && $nature === AccountNature::Result && $result === null) {
                throw InvalidFinancialReference::withMessages([
                    'nature' => 'Selecione uma classificação para o grupo antes de tornar as contas filhas de Resultado.',
                ]);
            }
            if ($this->analytical && ($natureChanges || $resultChanges) && $this->isUsed()) {
                throw InvalidFinancialReference::withMessages([
                    ($natureChanges ? 'nature' : 'result_classification') => 'Revise os vínculos com itens das contas filhas antes de alterar o grupo.',
                ]);
            }

            $this->nature = $nature;
            $this->result_classification = $result;
        }

        $code = $ancestor->code.substr($this->code, strlen($oldCode));
        self::ensureCodeLength($code);
        $this->code = $code;
        $this->level += $ancestor->level - $oldLevel;
    }

    private function place(?self $parent, string $code): void
    {
        if ($parent !== null && ($parent->account_id !== $this->account_id || $parent->kind !== $this->kind
            || $parent->analytical || (! $parent->active && $parent->id !== $this->parent_id))) {
            throw InvalidFinancialReference::withMessages([
                'parent_id' => 'Selecione um registro sintético ativo como superior.',
            ]);
        }

        if ($parent !== null && $this->exists
            && ($parent->id === $this->id || str_starts_with($parent->code, $this->code.'.'))) {
            throw InvalidFinancialReference::withMessages([
                'parent_id' => 'O registro e seus descendentes não podem ser seu superior.',
            ]);
        }

        self::ensureCodeLength($code);
        $prefix = $parent === null ? '' : $parent->code.'.';
        if (! str_starts_with($code, $prefix)
            || ! preg_match('/\A[1-9][0-9]{0,14}\z/', substr($code, strlen($prefix)))) {
            throw InvalidFinancialReference::withMessages([
                'code' => $prefix === '' ? 'Na raiz, informe um único número.' : 'Use '.$prefix.' seguido de um número.',
            ]);
        }

        $this->fill(['parent_id' => $parent?->id, 'code' => $code, 'level' => $parent === null ? 1 : $parent->level + 1]);
    }

    private static function ensureCodeLength(string $code): void
    {
        if (strlen($code) > 240) {
            throw InvalidFinancialReference::withMessages(['code' => 'O código deve ter até 240 caracteres.']);
        }
    }

    private function apply(CreateItemFinancialReferenceDTO|UpdateItemFinancialReferenceDTO $data, ?self $parent): void
    {
        $nature = $data->nature ?? $parent->nature ?? ($this->protected_root ? $this->nature : null);
        $result = $parent->result_classification ?? $data->resultClassification;
        if ($this->kind === FinancialReferenceKind::Plan->value) {
            if ($nature === null || ($parent !== null && $parent->nature !== $nature)) {
                throw InvalidFinancialReference::withMessages([
                    'nature' => $parent === null
                        ? 'Informe a natureza.' : 'Use a natureza da conta superior. Configure-a primeiro.',
                ]);
            }
            if ($result !== null && $nature !== AccountNature::Result) {
                throw InvalidFinancialReference::withMessages([
                    'result_classification' => 'A classificação é exclusiva de contas de Resultado.',
                ]);
            }
            if (($data->analytical || $parent?->protected_root) && $nature === AccountNature::Result && $result === null) {
                throw InvalidFinancialReference::withMessages([
                    'result_classification' => 'Informe a classificação de resultado.',
                ]);
            }
            if ($data->resultClassification !== null && $data->resultClassification !== $result) {
                throw InvalidFinancialReference::withMessages([
                    'result_classification' => 'Use a classificação de resultado da conta superior.',
                ]);
            }
        } elseif ($nature !== null || $result !== null) {
            throw InvalidFinancialReference::withMessages([
                'nature' => 'A natureza e a classificação pertencem ao plano de contas.',
            ]);
        }

        if (($data->transitory || $data->passThrough) && (! $data->analytical || $nature === null)) {
            throw InvalidFinancialReference::withMessages([
                'transitory' => 'Os indicadores são exclusivos de contas contábeis analíticas.',
            ]);
        }

        $this->fill([
            'name' => $data->name, 'analytical' => $data->analytical, 'nature' => $nature,
            'result_classification' => $result, 'active' => $data->active ?? $this->active,
            'transitory' => $data->transitory, 'pass_through' => $data->passThrough,
        ]);
    }

    public function ensureRemovable(): void
    {
        if ($this->protected_root) {
            throw InvalidFinancialReference::withMessages(['_form' => 'A raiz do modelo padrão é protegida.']);
        }

        if ($this->children()->exists() || $this->isUsed()) {
            throw InvalidFinancialReference::withMessages([
                '_form' => 'Remova os vínculos e os filhos antes de excluir.',
            ]);
        }
    }

    /** @return Builder<self> */
    private function children(): Builder
    {
        return self::where('account_id', $this->account_id)
            ->where('parent_id', $this->id);
    }

    private function isUsed(): bool
    {
        $scope = ['account_id' => $this->account_id];

        return DB::table('items')->where($scope)->where(fn ($query) => $query
            ->where('revenue_plan_id', $this->id)->orWhere('expense_plan_id', $this->id))->exists()
            || DB::table('item_allocations')->where($scope)->where('center_id', $this->id)->exists()
            || $this->isUsedByOtherModules();
    }

    private function isUsedByOtherModules(): bool
    {
        foreach (app()->tagged('classification.usage') as $usage) {
            if ($usage instanceof ClassificationUsage && $usage->usesReference($this->account_id, $this->id)) {
                return true;
            }
        }

        return false;
    }

    private function ensureCanDeactivate(): void
    {
        foreach (app()->tagged('classification.usage') as $usage) {
            $reason = $usage instanceof ClassificationUsage
                ? $usage->deactivationBlock($this->account_id, $this->id) : null;
            if ($reason !== null) {
                throw InvalidFinancialReference::withMessages(['active' => $reason]);
            }
        }
    }
}
