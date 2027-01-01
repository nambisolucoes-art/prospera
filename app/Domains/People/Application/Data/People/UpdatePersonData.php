<?php

declare(strict_types=1);

namespace App\Domains\People\Application\Data\People;

use App\Domains\People\Domain\Models\Person;
use App\Support\Contacts\ContactList;
use App\Support\TaxDocument;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Edição de uma pessoa da conta. Campos ausentes no envio mantêm o valor atual. */
final readonly class UpdatePersonData
{
    private const DETAIL_FIELDS = [
        'person_type',
        'document',
        'trade_name',
        'state_registration',
        'municipal_registration',
        'contact_name',
        'website',
        'address',
        'contacts',
    ];

    private const STATES = 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO';

    /**
     * @param  array<string,string|null>|null  $address
     * @param  list<array{type: string, name: string, value: string, active: bool}>  $contacts
     */
    public function __construct(
        public string $name,
        public string $personType,
        public ?string $document,
        public ?string $tradeName,
        public ?string $stateRegistration,
        public ?string $municipalRegistration,
        public ?string $contactName,
        public ?string $website,
        public ?array $address,
        public array $contacts,
    ) {}

    /**
     * @param  array<string,mixed>  $input
     *
     * @throws ValidationException
     */
    public static function fromInput(array $input, Person $existing): self
    {
        // Campos ausentes no envio mantêm o valor atual. Os contatos gravados não passam de novo pela validação.
        $current = Arr::except($existing->only([...self::DETAIL_FIELDS, 'name']), ['contacts']);

        $input = self::normalize(array_replace($current, $input));

        $validated = Validator::validate(
            $input,
            self::rules($existing->account_id, $existing->id, $input['person_type']),
            self::messages(),
        );

        $company = $validated['person_type'] === 'company';

        return new self(
            name: $validated['name'],
            personType: $validated['person_type'],
            document: $validated['document'] ?? null,
            tradeName: $company ? ($validated['trade_name'] ?? null) : null,
            stateRegistration: $validated['state_registration'] ?? null,
            municipalRegistration: $validated['municipal_registration'] ?? null,
            contactName: $validated['contact_name'] ?? null,
            website: $validated['website'] ?? null,
            address: $validated['address'] ?? null,
            contacts: array_key_exists('contacts', $input)
                ? ContactList::fromValidated($validated['contacts'])
                : $existing->contacts,
        );
    }

    /**
     * Edição pedida pelas telas de Clientes e Fornecedores: a identificação só muda quando autorizada.
     *
     * @param  array<string,mixed>  $input
     *
     * @throws ValidationException
     */
    public static function forCommercialReuse(
        array $input,
        Person $person,
        bool $allowIdentificationChange = false,
    ): self {
        if (! $allowIdentificationChange && array_key_exists('person_type', $input)) {
            throw ValidationException::withMessages([
                'person_type' => 'O tipo de pessoa usado para localizar o cadastro permanece fixo nesta etapa.',
            ]);
        }

        if (! $allowIdentificationChange && array_key_exists('document', $input)) {
            throw ValidationException::withMessages([
                'document' => 'O CPF ou CNPJ usado para localizar a pessoa permanece fixo neste cadastro.',
            ]);
        }

        if (is_array($input['address'] ?? null)) {
            $input['address'] = array_replace($person->address ?? [], $input['address']);
        }

        return self::fromInput($input, $person);
    }

    /** @return array<string,list<mixed>> */
    public static function rules(int $accountId, ?int $ignoreId, mixed $personType): array
    {
        $company = $personType === 'company';

        $documentRule = function (string $attribute, mixed $value, Closure $fail) use ($company): void {
            $document = match (true) {
                ! is_string($value) => null,
                $company => TaxDocument::cnpj($value),
                default => TaxDocument::cpf($value),
            };

            if ($document === null) {
                $fail($company ? 'Informe um CNPJ válido.' : 'Informe um CPF válido.');
            }
        };

        $uniqueDocument = Rule::unique('people', 'document')->where('account_id', $accountId)->ignore($ignoreId);

        return [
            'name' => ['required', 'string', 'max:255'],
            'person_type' => ['required', Rule::in(['individual', 'company'])],
            'document' => ['nullable', 'string', $documentRule, $uniqueDocument],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'state_registration' => ['nullable', 'string', 'max:30'],
            'municipal_registration' => ['nullable', 'string', 'max:30'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            ...ContactList::rules(),
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'address' => ['nullable', 'array:postal_code,street,number,complement,neighborhood,city,state'],
            'address.postal_code' => ['nullable', 'regex:/^\d{8}$/'],
            'address.street' => ['nullable', 'string', 'max:255'],
            'address.number' => ['nullable', 'string', 'max:30'],
            'address.complement' => ['nullable', 'string', 'max:150'],
            'address.neighborhood' => ['nullable', 'string', 'max:150'],
            'address.city' => ['nullable', 'string', 'max:150'],
            'address.state' => ['nullable', Rule::in(explode(' ', self::STATES))],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'name.string' => 'Informe um nome válido.',
            'name.max' => 'O nome deve ter até 255 caracteres.',
            'person_type.required' => 'Selecione o tipo de pessoa.',
            'person_type.in' => 'Selecione Pessoa física ou Pessoa jurídica.',
            'document.unique' => 'Já existe uma pessoa com este documento nesta conta.',
            'document.string' => 'Informe um CPF ou CNPJ válido.',
            ...ContactList::messages(),
            'website.url' => 'Informe um site iniciado por http:// ou https://.',
            'address.postal_code.regex' => 'Informe um CEP com 8 dígitos.',
            'address.state.in' => 'Selecione um estado válido.',
            'address.array' => 'Informe um endereço válido.',
            '*.string' => 'Informe um texto válido.',
            '*.max' => 'O valor informado excede o tamanho permitido.',
        ];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private static function normalize(array $input): array
    {
        $input['name'] = is_string($input['name'] ?? null) ? trim($input['name']) : null;

        foreach (self::DETAIL_FIELDS as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim($input[$field]) === '' ? null : trim($input[$field]);
            }
        }

        if (is_string($input['document'] ?? null)) {
            $input['document'] = TaxDocument::normalize($input['document']) ?: null;
        }

        if (is_array($input['address'] ?? null)) {
            foreach ($input['address'] as $key => $value) {
                if (is_string($value)) {
                    $input['address'][$key] = trim($value) === '' ? null : trim($value);
                }
            }

            if (is_string($input['address']['postal_code'] ?? null)) {
                $input['address']['postal_code'] = preg_replace('/[\s-]/', '', $input['address']['postal_code']);
            }

            if (is_string($input['address']['state'] ?? null)) {
                $input['address']['state'] = strtoupper($input['address']['state']);
            }
        }

        if (array_key_exists('contacts', $input)) {
            $input['contacts'] = ContactList::normalize($input['contacts']);
        }

        return $input;
    }
}
