<?php

declare(strict_types=1);

namespace App\Domains\Platform\Application\Data\Accounts;

use App\Domains\Platform\Domain\Models\Client;
use App\Support\Contacts\ContactList;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Dados da própria conta, editados por quem a administra. Documento, plano e situação não mudam aqui. */
final readonly class UpdateAccountProfileData
{
    private const STATES = 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO';

    /** @param  array<string,mixed>|null  $details */
    public function __construct(
        public string $name,
        public ?array $details,
    ) {}

    /**
     * @param  array<string,mixed>  $input
     *
     * @throws ValidationException
     */
    public static function fromInput(#[\SensitiveParameter] array $input, Client $client): self
    {
        $input = Arr::only($input, ['name', 'details']);

        $input = self::normalize($input);

        $validated = Validator::validate($input, self::rules($client), self::messages());

        if (array_key_exists('contacts', $validated['details'] ?? [])) {
            $validated['details']['contacts'] = ContactList::fromValidated($validated['details']['contacts']);
        }

        return new self(
            name: $validated['name'],
            details: $validated['details'] ?? null,
        );
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private static function normalize(#[\SensitiveParameter] array $input): array
    {
        if (is_string($input['name'] ?? null)) {
            $input['name'] = trim($input['name']);
        }

        if (! is_array($input['details'] ?? null)) {
            return $input;
        }

        if (is_string($input['details']['address']['postal_code'] ?? null)) {
            $input['details']['address']['postal_code'] = preg_replace(
                '/[.\/()\s-]+/',
                '',
                $input['details']['address']['postal_code'],
            );
        }

        if (array_key_exists('contacts', $input['details'])) {
            $input['details']['contacts'] = ContactList::normalize($input['details']['contacts']);
        }

        return $input;
    }

    /** @return array<string,list<mixed>> */
    public static function rules(Client $client): array
    {
        $company = $client->person_type === 'company';

        return [
            'name' => ['required', 'string', 'max:255'],
            'details' => ['sometimes', 'array:trade_name,address,contacts'],
            'details.trade_name' => [Rule::excludeIf(! $company), 'nullable', 'string', 'max:255'],
            'details.address' => ['sometimes', 'array:postal_code,street,number,complement,neighborhood,city,state'],
            'details.address.postal_code' => ['nullable', 'digits:8'],
            'details.address.street' => ['nullable', 'string', 'max:255'],
            'details.address.number' => ['nullable', 'string', 'max:10'],
            'details.address.complement' => ['nullable', 'string', 'max:255'],
            'details.address.neighborhood' => ['nullable', 'string', 'max:255'],
            'details.address.city' => ['nullable', 'string', 'max:255'],
            'details.address.state' => ['nullable', Rule::in(explode(' ', self::STATES))],
            ...ContactList::rules('details.contacts'),
        ];
    }

    /** @return array<string,string|array<string,string>> */
    public static function messages(): array
    {
        return [
            'string' => 'Informe um texto válido.',
            'max' => ['string' => 'Use até :max caracteres.'],
            'array' => 'Revise as informações deste grupo.',
            'name.required' => 'Informe o nome ou a razão social.',
            'details.address.postal_code.digits' => 'Informe um CEP com 8 dígitos.',
            'details.address.state.in' => 'Selecione um estado válido.',
            ...ContactList::messages('details.contacts'),
        ];
    }
}
