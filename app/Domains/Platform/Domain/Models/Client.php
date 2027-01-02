<?php

declare(strict_types=1);

namespace App\Domains\Platform\Domain\Models;

use App\Domains\Access\Domain\Models\AccountMembership;
use App\Domains\Accounting\Domain\DTOs\UpdateAccountingRequirementsDTO;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;
use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Platform\Application\Queries\Accounts\ListAccountCodesStartingWithQuery;
use App\Domains\Platform\Domain\DTOs\Accounts\CreateAccountDTO;
use App\Domains\Platform\Domain\DTOs\Accounts\UpdateAccountDTO;
use App\Domains\Platform\Domain\ValueObjects\AccountCode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $code
 * @property array<string, mixed>|null $details
 * @property array<string, array{plan_required: bool, cost_center_required: bool}>|null $accounting_requirements
 */
#[Fillable(['name', 'person_type', 'document', 'active', 'details', 'plan'])]
class Client extends Model implements Auditable
{
    use AuditsChanges;

    protected $hidden = ['accounting_requirements'];

    public static function auditType(): string
    {
        return 'account';
    }

    /** @return array<string,string> */
    public static function auditedFields(): array
    {
        return [
            'code' => 'Código da URL',
            'name' => 'Nome',
            'person_type' => 'Tipo de pessoa',
            'document' => 'Documento',
            'active' => 'Situação',
            'plan' => 'Plano',
            'details.trade_name' => 'Nome fantasia',
            'details.contacts' => 'Contatos',
            'details.address.postal_code' => 'CEP',
            'details.address.street' => 'Logradouro',
            'details.address.number' => 'Número',
            'details.address.complement' => 'Complemento',
            'details.address.neighborhood' => 'Bairro',
            'details.address.city' => 'Cidade',
            'details.address.state' => 'Estado',
            'accounting_requirements.items.plan_required' => 'Plano de contas obrigatório em Itens',
            'accounting_requirements.items.cost_center_required' => 'Centro de custos obrigatório em Itens',
            'accounting_requirements.financial-accounts.plan_required' => 'Plano de contas obrigatório em Contas financeiras',
            'accounting_requirements.card-terminals.plan_required' => 'Plano de contas obrigatório em Maquinetas',
            'accounting_requirements.corporate-cards.plan_required' => 'Plano de contas obrigatório em Cartões da empresa',
        ];
    }

    public function accountingRequirements(AccountingModule $module): AccountingRequirements
    {
        $requirements = $this->accounting_requirements[$module->value] ?? [];

        return AccountingRequirements::from(
            $requirements['plan_required'] ?? $module->planRequiredByDefault(),
            $requirements['cost_center_required'] ?? false,
        );
    }

    public function reviseAccountingRequirements(UpdateAccountingRequirementsDTO $data): void
    {
        if ($data->requirements->toArray() === $this->accountingRequirements($data->module)->toArray()) {
            return;
        }

        $this->accounting_requirements = array_replace(
            $this->accounting_requirements ?? [],
            [$data->module->value => $data->requirements->toArray()],
        );
    }

    protected static function booted(): void
    {
        // Código público da URL (E09): sugerido pelo nome fantasia ou pelo nome, só na criação.
        static::creating(function (Client $account): void {
            if (filled($account->code)) {
                return;
            }

            $tradeName = $account->details['trade_name'] ?? null;
            $base = AccountCode::suggestFrom(filled($tradeName) ? (string) $tradeName : (string) $account->name);
            $account->code = AccountCode::firstAvailable($base, app(ListAccountCodesStartingWithQuery::class)->execute($base));
        });

        static::updating(function (Client $account): void {
            if ($account->isDirty('code')) {
                throw new \LogicException('O código da conta é imutável.');
            }
        });
    }

    public function auditAccountId(): ?int
    {
        return $this->getKey() === null ? null : (int) $this->getKey();
    }

    public static function register(CreateAccountDTO $data): self
    {
        return new self([
            'name' => $data->name,
            'plan' => $data->plan,
            'person_type' => $data->personType,
            'document' => $data->document,
            'active' => $data->active,
            'details' => $data->details,
        ]);
    }

    public function revise(UpdateAccountDTO $data): void
    {
        // Os detalhes enviados se somam aos atuais; a lista de contatos é substituída inteira.
        $details = $this->details;

        if ($data->details !== null) {
            $details = array_replace_recursive($this->details ?? [], $data->details);

            if (isset($data->details['contacts'])) {
                $details['contacts'] = $data->details['contacts'];
            }
        }

        $this->fill([
            'name' => $data->name,
            'plan' => $data->plan,
            'person_type' => $data->personType,
            'document' => $data->document,
            'active' => $data->active,
            'details' => $details,
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'details' => 'array', 'accounting_requirements' => 'array'];
    }

    /** @return HasMany<AccountMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(AccountMembership::class, 'account_id');
    }
}
