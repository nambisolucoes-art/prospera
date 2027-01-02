<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $account_id
 * @property int $company_id
 * @property int $type_id
 * @property ?int $bank_id
 * @property string $name
 * @property ?int $plan_id
 * @property ?string $branch
 * @property ?string $number
 * @property ?string $purpose
 * @property bool $allows_negative
 * @property bool $system_managed
 * @property ?string $technical_key
 * @property ?int $opening_operation_id
 * @property ?string $opening_on
 * @property bool $active
 * @property FinancialAccountType $type
 */
#[Fillable([
    'account_id', 'company_id', 'type_id', 'bank_id', 'name', 'normalized_name', 'branch', 'branch_digit', 'number',
    'number_digit', 'purpose', 'plan_id', 'allows_negative', 'system_managed', 'technical_key', 'active',
])]
class FinancialAccount extends Model implements Auditable
{
    use AuditsChanges;

    public const DEFAULT_CASH = 'default_cash';

    private const BANK_FIELDS = ['bank_id', 'branch', 'branch_digit', 'number', 'number_digit'];

    protected $attributes = ['active' => true, 'allows_negative' => false, 'system_managed' => false];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'allows_negative' => 'boolean', 'system_managed' => 'boolean'];
    }

    /** @return BelongsTo<FinancialAccountType,$this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(FinancialAccountType::class, 'type_id');
    }

    public static function auditType(): string
    {
        return 'financial-account';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'type_id' => 'Tipo', 'bank_id' => 'Banco',
            'name' => 'Nome', 'branch' => 'Agência', 'branch_digit' => 'Dígito da agência', 'number' => 'Número',
            'number_digit' => 'Dígito da conta', 'purpose' => 'Finalidade', 'plan_id' => 'Plano de contas',
            'allows_negative' => 'Permite saldo negativo', 'opening_on' => 'Data do saldo inicial',
            'active' => 'Situação',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'normalized_name' => 'Derivado do nome, sem informação própria.',
            'system_managed' => 'Marca das contas criadas por maquinetas, cartões e cheques.',
            'technical_key' => 'Chave do Fundo Fixo e das contas de cheques.', 'opening_operation_id' => 'A operação tem auditoria própria.',
        ];
    }

    public static function register(
        FinancialAccountDTO $data,
        FinancialAccountType $type,
        ?ItemFinancialReference $plan,
        int $companyId,
        ?string $technicalKey = null,
        bool $systemManaged = false,
    ): self {
        $account = new self([
            'account_id' => $type->account_id, 'company_id' => $companyId, 'technical_key' => $technicalKey,
            'system_managed' => $systemManaged,
        ]);
        $account->apply($data, $type, $plan);

        return $account;
    }

    public function revise(FinancialAccountDTO $data, FinancialAccountType $type, ?ItemFinancialReference $plan): void
    {
        $previousNature = $this->type->nature;
        $this->apply($data, $type, $plan);
        if (! $this->hasMovements()) {
            return;
        }
        if ($this->isDirty('type_id') && $previousNature !== $type->nature) {
            throw ValidationException::withMessages([
                'type_id' => 'Depois do primeiro movimento, escolha um tipo da mesma natureza.',
            ]);
        }
        if ($this->isDirty(self::BANK_FIELDS) && $data->bankReason === null) {
            throw ValidationException::withMessages([
                'bank_reason' => 'Esta conta já tem movimento. Explique a correção dos dados bancários.',
            ]);
        }
    }

    /** Mesmo banco, agência e número em outra conta: avisa, sem impedir. */
    public function ensureDistinctBankData(bool $acknowledged): void
    {
        if ($acknowledged || $this->number === null || ! $this->isDirty(self::BANK_FIELDS)) {
            return;
        }
        $same = self::query()->where('company_id', $this->company_id)->where('bank_id', $this->bank_id)
            ->where('branch', $this->branch)->where('number', $this->number)->whereKeyNot($this->id ?? 0)->value('name');
        if ($same !== null) {
            throw ValidationException::withMessages([
                'acknowledged' => 'A conta '.$same.' já usa este banco, agência e número. Confirme para salvar.',
            ]);
        }
    }

    public function hasMovements(): bool
    {
        return DB::table('financial_movements')->where('financial_account_id', $this->id)->exists()
            || $this->opening_operation_id !== null;
    }

    public function openAt(int $operationId, string $date): void
    {
        $this->opening_operation_id = $operationId;
        $this->opening_on = $date;
    }

    public function clearOpening(): void
    {
        $this->opening_operation_id = null;
        $this->opening_on = null;
    }

    private function apply(FinancialAccountDTO $data, FinancialAccountType $type, ?ItemFinancialReference $plan): void
    {
        $nature = $type->nature;
        $bank = $nature->usesBank();
        $errors = [];
        if (! $this->system_managed && ! in_array($nature, FinancialAccountNature::selectable(), true)) {
            $errors['type_id'] = 'Contas de cartão e de cheque são criadas pelo sistema. Escolha outro tipo.';
        }
        if (! $this->system_managed && $bank && $data->bankId === null) {
            $errors['bank_id'] = 'Selecione o banco.';
        }
        if ($type->requires_branch && blank($data->branch)) {
            $errors['branch'] = 'Informe a agência.';
        }
        if ($type->requires_number && blank($data->number)) {
            $errors['number'] = 'Informe o número da conta.';
        }
        if (! $bank && ($data->bankId !== null || filled($data->branch) || filled($data->number))) {
            $errors['bank_id'] = 'Este tipo de conta não usa dados bancários.';
        }
        if ($nature === FinancialAccountNature::Transit && blank($data->purpose)) {
            $errors['purpose'] = 'Informe a finalidade da conta.';
        }
        $natures = match ($nature) {
            FinancialAccountNature::CardPayable, FinancialAccountNature::CheckPayable => ['liability'],
            FinancialAccountNature::Transit => ['asset', 'liability'],
            default => ['asset'],
        };
        if ($plan !== null && ($plan->kind !== 'plan' || ! $plan->analytical
            || ! in_array($plan->nature?->value, $natures, true) || (! $plan->active && $plan->id !== $this->plan_id))) {
            $errors['plan_id'] = 'Selecione uma conta analítica e ativa de '
                .($natures === ['liability'] ? 'Passivo.' : ($natures === ['asset'] ? 'Ativo.' : 'Ativo ou Passivo.'));
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->fill([
            'type_id' => $type->id, 'name' => NormalizedName::display($data->name),
            'normalized_name' => NormalizedName::key($data->name), 'plan_id' => $plan?->id,
            'allows_negative' => $data->allowsNegative,
            'bank_id' => $bank ? $data->bankId : null, 'branch' => $bank ? $data->branch : null,
            'branch_digit' => $bank ? $data->branchDigit : null, 'number' => $bank ? $data->number : null,
            'number_digit' => $bank ? $data->numberDigit : null,
            'purpose' => $nature === FinancialAccountNature::Transit ? $data->purpose : null,
        ]);
        $this->setRelation('type', $type);
    }
}
