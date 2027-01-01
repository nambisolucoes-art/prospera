<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Telefones, WhatsApp e e-mails soltos viram uma única lista de contatos em Pessoas, contas e estabelecimentos.
 * Nenhum valor é descartado: cada um vira um contato ativo com o nome do próprio tipo.
 */
return new class extends Migration
{
    private const LABELS = ['phone' => 'Telefone', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail'];

    public function up(): void
    {
        foreach (['people', 'establishments'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json('contacts')->nullable());

            DB::table($table)->orderBy('id')->each(function (object $row) use ($table): void {
                $contacts = $this->contacts(
                    phones: [$row->phone, ...$this->decode($row->additional_phones)],
                    whatsapps: [$row->whatsapp],
                    emails: [$row->email, ...$this->decode($row->additional_emails)],
                );

                DB::table($table)->where('id', $row->id)->update([
                    'contacts' => json_encode($contacts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            });
        }

        // Em Pessoas, `email` continua como cópia do primeiro e-mail ativo, usada na busca e nas listagens.
        DB::table('people')->orderBy('id')->each(function (object $row): void {
            DB::table('people')->where('id', $row->id)->update([
                'email' => $this->values($this->decode($row->contacts), 'email')[0] ?? null,
            ]);
        });

        DB::table('clients')->orderBy('id')->each(function (object $row): void {
            $details = $this->decode($row->details);
            $legacy = array_filter($this->decode($details['phones'] ?? null), is_array(...));
            $numbers = fn (bool $whatsapp): array => array_column(
                array_filter($legacy, fn (array $phone): bool => (($phone['type'] ?? null) === 'whatsapp') === $whatsapp),
                'number',
            );

            $contacts = $this->contacts(
                phones: [
                    ...(array_key_exists('phone', $details) ? [$details['phone']] : $numbers(false)),
                    ...$this->decode($details['additional_phones'] ?? null),
                ],
                whatsapps: array_key_exists('whatsapp', $details) ? [$details['whatsapp']] : $numbers(true),
                emails: [$row->email, ...$this->decode($details['additional_emails'] ?? null)],
            );

            unset(
                $details['phone'],
                $details['whatsapp'],
                $details['phones'],
                $details['additional_phones'],
                $details['additional_emails'],
            );

            if ($contacts !== []) {
                $details['contacts'] = $contacts;
            }

            DB::table('clients')->where('id', $row->id)->update([
                'details' => $details === [] && $row->details === null
                    ? null
                    : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        });

        Schema::table('people', fn (Blueprint $table) => $table->dropColumn([
            'phone', 'whatsapp', 'additional_phones', 'additional_emails',
        ]));
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn([
            'phone', 'whatsapp', 'email', 'additional_phones', 'additional_emails',
        ]));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('email'));
    }

    /** Volta aos campos soltos. O nome e a situação de cada contato não existem nesse formato. */
    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->string('email')->nullable());
        Schema::table('people', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->json('additional_phones')->nullable();
            $table->json('additional_emails')->nullable();
        });
        Schema::table('establishments', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->string('email')->nullable();
            $table->json('additional_phones')->nullable();
            $table->json('additional_emails')->nullable();
        });

        foreach (['people', 'establishments'] as $table) {
            DB::table($table)->orderBy('id')->each(function (object $row) use ($table): void {
                $fields = $this->fields($this->decode($row->contacts));
                $fields['additional_phones'] = json_encode($fields['additional_phones']);
                $fields['additional_emails'] = json_encode($fields['additional_emails']);

                DB::table($table)->where('id', $row->id)->update($fields);
            });

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('contacts'));
        }

        DB::table('clients')->whereNotNull('details')->orderBy('id')->each(function (object $row): void {
            $details = $this->decode($row->details);
            $fields = $this->fields($this->decode($details['contacts'] ?? null));
            $email = $fields['email'];
            unset($details['contacts'], $fields['email']);

            DB::table('clients')->where('id', $row->id)->update([
                'email' => $email,
                'details' => json_encode([...$details, ...$fields], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        });
    }

    /**
     * @param  array<int,mixed>  $phones
     * @param  array<int,mixed>  $whatsapps
     * @param  array<int,mixed>  $emails
     * @return list<array{type: string, name: string, value: string, active: bool}>
     */
    private function contacts(array $phones, array $whatsapps, array $emails): array
    {
        $contacts = [];

        foreach (['phone' => $phones, 'whatsapp' => $whatsapps, 'email' => $emails] as $type => $values) {
            foreach ($values as $value) {
                $value = is_string($value) ? trim($value) : '';
                $value = $type === 'email' ? mb_strtolower($value) : preg_replace('/[.\/()\s-]+/', '', $value);

                if ($value !== '') {
                    $contacts[$type.':'.$value] = [
                        'type' => $type, 'name' => self::LABELS[$type], 'value' => $value, 'active' => true,
                    ];
                }
            }
        }

        return array_values($contacts);
    }

    /**
     * @param  array<int,array<string,mixed>>  $contacts
     * @return array<string,mixed>
     */
    private function fields(array $contacts): array
    {
        $phones = [
            ...$this->values($contacts, 'phone'),
            ...$this->values($contacts, 'cell_phone'),
            ...$this->values($contacts, 'billing_phone'),
        ];
        $whatsapps = [...$this->values($contacts, 'whatsapp'), ...$this->values($contacts, 'billing_whatsapp')];
        $emails = [...$this->values($contacts, 'email'), ...$this->values($contacts, 'billing_email')];

        return [
            'phone' => $phones[0] ?? null,
            'whatsapp' => $whatsapps[0] ?? null,
            'email' => $emails[0] ?? null,
            'additional_phones' => [...array_slice($phones, 1), ...array_slice($whatsapps, 1)],
            'additional_emails' => array_slice($emails, 1),
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>  $contacts
     * @return list<string>
     */
    private function values(array $contacts, string $type): array
    {
        return array_column(
            array_filter($contacts, fn (array $contact): bool => $contact['type'] === $type),
            'value',
        );
    }

    /** @return array<array-key,mixed> */
    private function decode(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? $decoded : [];
    }
};
