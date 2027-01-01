<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Application\Context\EffectivePermissions;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\People\Application\Actions\RegisterCommercialRelationAction;
use App\Domains\People\Application\Data\CommercialRelations\RegisterCommercialRelationData;
use App\Domains\People\Domain\Enums\CommercialRole;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\TaxDocument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cadastro rápido na ficha: reaproveita a pessoa do documento e cria só a relação que falta. */
final readonly class CreateCounterpartyAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private EffectivePermissions $permissions,
        private RegisterCommercialRelationAction $register,
    ) {}

    /**
     * @param  array<string,mixed>  $input  Tipo de pessoa, documento e nome
     * @return array{value:string,label:string}
     */
    public function execute(array $input, AccessNode $node, EntryDirection $direction): array
    {
        $this->authorize->execute($direction, 'create', $node);
        $role = $direction === EntryDirection::Receivable ? CommercialRole::Customer : CommercialRole::Supplier;

        return AuditLog::transaction(function () use ($input, $node, $role): array {
            $account = Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            abort_unless($role->allows($this->permissions, Auth::user() ?? abort(401), 'create', $context->companyId), 403);

            $document = trim((string) ($input['document'] ?? ''));
            $parsed = TaxDocument::cpf($document) ?? TaxDocument::cnpj($document);
            if ($parsed === null) {
                throw ValidationException::withMessages(['document' => 'Informe um CPF ou CNPJ válido.']);
            }
            $personId = DB::table('people')->where('account_id', $node->accountId)->where('document', $parsed->value())->value('id');
            $relation = $personId === null ? null : DB::table($role->table())->where('company_id', $context->companyId)
                ->where('person_id', $personId)->first(['id', 'active']);
            if ($relation !== null && ! $relation->active) {
                throw ValidationException::withMessages([
                    'document' => 'Este cadastro existe e está inativo. Reative em '.$role->pluralLabel().'.',
                ]);
            }
            if ($relation === null) {
                $company = Company::query()->where('account_id', $node->accountId)->findOrFail($context->companyId);
                $values = $personId === null
                    ? ['name' => $input['name'] ?? null, 'document' => $document, 'person_type' => $parsed->isCpf() ? 'individual' : 'company']
                    : ['person_id' => (int) $personId];
                $data = RegisterCommercialRelationData::fromInput($values, $role, $company, $node->accountId);
                $this->register->execute($data, $account, $company);
            }
            $row = DB::table($role->table())->join('people', 'people.id', '=', $role->table().'.person_id')
                ->where($role->table().'.company_id', $context->companyId)->where('people.document', $parsed->value())
                ->where('people.account_id', $node->accountId)->first([$role->table().'.id', 'people.name']);

            return ['value' => (string) $row?->id, 'label' => (string) $row?->name];
        });
    }
}
