<?php

declare(strict_types=1);

namespace App\Domains\People\Domain\Models;

use App\Domains\Access\Domain\Models\AccountMembership;
use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Customers\Domain\Models\Customer;
use App\Domains\Employees\Domain\Models\Employee;
use App\Domains\People\Domain\DTOs\People\CreatePersonDTO;
use App\Domains\People\Domain\DTOs\People\UpdatePersonDTO;
use App\Domains\Suppliers\Domain\Models\Supplier;
use App\Domains\Tags\Domain\Concerns\NamesAuditedTags;
use App\Domains\Tags\Domain\Models\Tag;
use App\Models\User;
use App\Support\Contacts\ContactList;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Validation\ValidationException;

/**
 * @property string|null $document
 * @property string|null $email Primeiro e-mail ativo dos contatos, derivado deles para busca e listagem
 * @property list<array{type: string, name: string, value: string, active: bool}> $contacts
 * @property string $person_type
 */
#[Fillable([
    'name',
    'email',
    'account_id',
    'person_type',
    'document',
    'trade_name',
    'state_registration',
    'municipal_registration',
    'contact_name',
    'website',
    'address',
    'contacts',
])]
class Person extends Model implements Auditable
{
    use AuditsChanges;
    use NamesAuditedTags {
        NamesAuditedTags::auditRelationNames insteadof AuditsChanges;
    }

    /**
     * Identificação central: alterá-la exige cobrir todas as empresas relacionadas (seção 10.2.1).
     */
    public const IDENTIFICATION_FIELDS = [
        'name',
        'person_type',
        'document',
        'trade_name',
        'state_registration',
        'municipal_registration',
    ];

    /**
     * Contatos e endereço centrais: alterá-los exige cobrir pelo menos uma empresa relacionada.
     */
    public const CONTACT_FIELDS = [
        'contacts',
        'website',
        'contact_name',
        'address',
    ];

    protected $attributes = [
        'person_type' => 'individual',
        'contacts' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'contacts' => 'array',
        ];
    }

    public static function auditType(): string
    {
        return 'person';
    }

    /** @return array<string,string> */
    public static function auditedFields(): array
    {
        return [
            'name' => 'Nome',
            'contacts' => 'Contatos',
            'account_id' => 'Conta',
            'person_type' => 'Tipo de pessoa',
            'document' => 'CPF ou CNPJ',
            'trade_name' => 'Nome fantasia',
            'state_registration' => 'Inscrição estadual',
            'municipal_registration' => 'Inscrição municipal',
            'contact_name' => 'Pessoa de contato',
            'website' => 'Site',
            'address.postal_code' => 'CEP',
            'address.street' => 'Logradouro',
            'address.number' => 'Número',
            'address.complement' => 'Complemento',
            'address.neighborhood' => 'Bairro',
            'address.city' => 'Cidade',
            'address.state' => 'Estado',
        ];
    }

    /** @return array<string,string> */
    public static function unauditedFields(): array
    {
        return ['email' => 'Primeiro e-mail ativo dos contatos, gravado para a busca e as listagens.'];
    }

    public static function register(CreatePersonDTO $data, int $accountId): self
    {
        return new self([
            'account_id' => $accountId,
            'name' => $data->name,
            'email' => ContactList::primaryEmail($data->contacts),
            'person_type' => $data->personType,
            'document' => $data->document,
            'trade_name' => $data->tradeName,
            'state_registration' => $data->stateRegistration,
            'municipal_registration' => $data->municipalRegistration,
            'contact_name' => $data->contactName,
            'website' => $data->website,
            'address' => $data->address,
            'contacts' => $data->contacts,
        ]);
    }

    public function revise(UpdatePersonDTO $data): void
    {
        $this->fill([
            'name' => $data->name,
            'email' => ContactList::primaryEmail($data->contacts),
            'person_type' => $data->personType,
            'document' => $data->document,
            'trade_name' => $data->tradeName,
            'state_registration' => $data->stateRegistration,
            'municipal_registration' => $data->municipalRegistration,
            'contact_name' => $data->contactName,
            'website' => $data->website,
            'address' => $data->address,
            'contacts' => $data->contacts,
        ]);
    }

    /** @param array<int,int> $tagIds */
    public function assignTags(array $tagIds): void
    {
        // Trava as etiquetas para que uma exclusão não concorra com o vínculo.
        $tags = Tag::where('account_id', $this->account_id)
            ->whereIn('id', $tagIds)
            ->lockForUpdate()
            ->get();

        $before = $this->tags()->pluck('tags.id')->all();

        // Etiqueta inativa só permanece quando a pessoa já a possuía.
        if (
            $tags->count() !== count($tagIds)
            || $tags->contains(fn (Tag $tag) => ! $tag->active && ! in_array($tag->id, $before, true))
        ) {
            throw ValidationException::withMessages([
                'tag_ids' => 'Selecione etiquetas ativas desta conta.',
            ]);
        }

        $this->tags()->sync($tagIds);
        $this->recordAuditFieldChange('tag_ids', $before, $tagIds, 'Etiquetas');
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @return HasMany<Supplier, $this> */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** @return HasOneThrough<User, AccountMembership, $this> */
    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, AccountMembership::class, 'person_id', 'id', 'id', 'user_id');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }
}
