<?php

declare(strict_types=1);

namespace App\Support\Contacts;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Lista de contatos de um cadastro. Cada contato tem tipo, nome, descrição (o número ou o e-mail) e situação.
 * Reúne o formato, a limpeza e as regras usadas pelos Data de Pessoas, contas e estabelecimentos.
 *
 * @phpstan-type Contact array{type: string, name: string, value: string, active: bool}
 */
final class ContactList
{
    private const MAX = 50;

    /** Telefones ficam só com dígitos e e-mails em minúsculas; valores inesperados seguem para a validação. */
    public static function normalize(mixed $contacts): mixed
    {
        if ($contacts === null || $contacts === '') {
            return [];
        }

        if (! is_array($contacts)) {
            return $contacts;
        }

        return array_map(static function (mixed $contact): mixed {
            if (! is_array($contact)) {
                return $contact;
            }

            foreach (['type', 'name', 'value'] as $field) {
                if (is_string($contact[$field] ?? null)) {
                    $contact[$field] = trim($contact[$field]);
                }
            }

            $type = self::type($contact);

            if ($type !== null && is_string($contact['value'] ?? null)) {
                $contact['value'] = $type->isEmail()
                    ? mb_strtolower($contact['value'])
                    : preg_replace('/[.\/()\s-]+/', '', $contact['value']);
            }

            return $contact;
        }, $contacts);
    }

    /**
     * @param  bool  $phoneRequired  exige ao menos um telefone, celular ou WhatsApp ativo
     * @return array<string,list<mixed>>
     */
    public static function rules(string $field = 'contacts', bool $phoneRequired = false): array
    {
        $hasPhone = static function (string $attribute, mixed $value, Closure $fail): void {
            foreach (is_array($value) ? $value : [] as $contact) {
                $type = is_array($contact) ? self::type($contact) : null;

                if ($type !== null && ! $type->isEmail() && filter_var($contact['active'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                    return;
                }
            }

            $fail('Adicione ao menos um telefone, celular ou WhatsApp ativo.');
        };

        // O tipo escolhido define se a descrição é um número com DDD ou um e-mail.
        $matchesType = static function (string $attribute, mixed $value, Closure $fail, Validator $validator): void {
            $contact = Arr::get($validator->getData(), Str::beforeLast($attribute, '.'));
            $type = is_array($contact) ? self::type($contact) : null;

            if ($type?->isEmail() === true && ! $validator->validateEmail($attribute, $value, [])) {
                $fail('Informe um e-mail válido.');
            }

            if ($type?->isEmail() === false && preg_match('/\A\d{10,11}\z/', $value) !== 1) {
                $fail('Informe o número com DDD e 10 ou 11 dígitos.');
            }
        };

        return [
            $field => [
                ...($phoneRequired ? ['required'] : ['sometimes', 'nullable']),
                'array',
                'list',
                'max:'.self::MAX,
                ...($phoneRequired ? [$hasPhone] : []),
            ],
            $field.'.*' => ['array:type,name,value,active'],
            $field.'.*.type' => ['required', Rule::enum(ContactType::class)],
            $field.'.*.name' => ['required', 'string', 'max:150'],
            $field.'.*.value' => ['bail', 'required', 'string', 'max:255', $matchesType],
            $field.'.*.active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(string $field = 'contacts'): array
    {
        return [
            $field.'.required' => 'Adicione ao menos um telefone, celular ou WhatsApp ativo.',
            $field.'.array' => 'Informe uma lista de contatos.',
            $field.'.list' => 'Informe uma lista de contatos.',
            $field.'.max' => 'Adicione até '.self::MAX.' contatos.',
            $field.'.*.array' => 'Informe um contato válido.',
            $field.'.*.type.required' => 'O tipo é obrigatório.',
            $field.'.*.type' => 'Selecione um tipo de contato válido.',
            $field.'.*.name.required' => 'O nome é obrigatório.',
            $field.'.*.name.string' => 'Informe um nome válido.',
            $field.'.*.name.max' => 'O nome deve ter até 150 caracteres.',
            $field.'.*.value.required' => 'A descrição é obrigatória.',
            $field.'.*.value.string' => 'Informe uma descrição válida.',
            $field.'.*.value.max' => 'A descrição deve ter até 255 caracteres.',
            $field.'.*.active.boolean' => 'Selecione uma situação válida.',
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>|null  $contacts
     * @return list<Contact>
     */
    public static function fromValidated(?array $contacts): array
    {
        return array_values(array_map(static fn (array $contact): array => [
            'type' => (string) $contact['type'],
            'name' => (string) $contact['name'],
            'value' => (string) $contact['value'],
            'active' => filter_var($contact['active'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ], $contacts ?? []));
    }

    /**
     * Contato que o sistema cria sozinho, com o nome do próprio tipo.
     *
     * @return Contact
     */
    public static function entry(ContactType $type, string $value): array
    {
        return ['type' => $type->value, 'name' => $type->label(), 'value' => $value, 'active' => true];
    }

    /** @param array<int,array<string,mixed>> $contacts */
    public static function primaryEmail(array $contacts): ?string
    {
        return self::first($contacts, email: true);
    }

    /** @param array<int,array<string,mixed>> $contacts */
    public static function primaryPhone(array $contacts): ?string
    {
        return self::first($contacts, email: false);
    }

    /** Número brasileiro com DDD no formato de leitura; qualquer outro texto volta igual. */
    public static function formatPhone(string $phone): string
    {
        return preg_replace('/\A(\d{2})(\d{4,5})(\d{4})\z/', '($1) $2-$3', $phone) ?? $phone;
    }

    /** @param array<string,mixed> $contact */
    public static function describe(array $contact): string
    {
        $type = self::type($contact);
        $value = (string) ($contact['value'] ?? '');
        $name = (string) ($contact['name'] ?? '');
        $label = $type?->label() ?? 'Contato';

        return $label.($name === '' || $name === $label ? '' : ' ('.$name.')').': '
            .($type?->isEmail() === true ? $value : self::formatPhone($value))
            .(($contact['active'] ?? true) ? '' : ', inativo');
    }

    /** @param array<int,array<string,mixed>> $contacts */
    private static function first(array $contacts, bool $email): ?string
    {
        foreach ($contacts as $contact) {
            if (($contact['active'] ?? true) && self::type($contact)?->isEmail() === $email) {
                return (string) $contact['value'];
            }
        }

        return null;
    }

    /** @param array<array-key,mixed> $contact */
    private static function type(array $contact): ?ContactType
    {
        return is_string($contact['type'] ?? null) ? ContactType::tryFrom($contact['type']) : null;
    }
}
