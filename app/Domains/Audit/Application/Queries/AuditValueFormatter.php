<?php

declare(strict_types=1);

namespace App\Domains\Audit\Application\Queries;

use App\Domains\Audit\Domain\Models\AuditRecord;
use App\Support\Contacts\ContactList;

final class AuditValueFormatter
{
    /** @return array<int,array{label:string,before:mixed,after:mixed}> */
    public function changes(AuditRecord $record): array
    {
        $changes = [];
        foreach ($record->changes as $field => $change) {
            $changes[] = [
                'label' => $change['label'],
                'before' => $this->value($record->entity_type, $field, $change['before']),
                'after' => $this->value($record->entity_type, $field, $change['after']),
            ];
        }

        return $changes;
    }

    private function value(string $entity, string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (in_array($field, ['contacts', 'details.contacts'], true) && is_array($value)) {
            return array_map(
                static fn (mixed $contact): mixed => is_array($contact) ? ContactList::describe($contact) : $contact,
                $value,
            );
        }

        // Campos do histórico anterior à lista de contatos e dos contatos profissionais.
        $phoneFields = [
            'phone',
            'whatsapp',
            'additional_phones',
            'details.phone',
            'details.whatsapp',
            'details.additional_phones',
        ];

        if (in_array($field, $phoneFields, true)) {
            $format = static fn (mixed $phone): mixed => is_string($phone)
                ? ContactList::formatPhone($phone)
                : $phone;

            return is_array($value) ? array_map($format, $value) : $format($value);
        }

        // Rótulos das opções declarados por tipo e campo em config/audit.php, sem consultar os domínios.
        $labels = config('audit.values.'.$entity.'.'.$field, []);

        if (is_string($value) && isset($labels[$value])) {
            return $labels[$value];
        }
        if (is_bool($value)) {
            return match ($field) {
                // Pontos ficam no histórico anterior à E04; estabelecimentos usam o masculino.
                'active' => in_array($entity, ['point', 'establishment'], true)
                    ? ($value ? 'Ativo' : 'Inativo')
                    : ($value ? 'Ativa' : 'Inativa'),
                'access_enabled' => $value ? 'Habilitado' : 'Revogado',
                default => $value ? 'Sim' : 'Não',
            };
        }

        return $value;
    }
}
