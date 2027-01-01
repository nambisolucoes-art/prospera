<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Conversão dos telefones, WhatsApp e e-mails soltos em lista de contatos, sem perder valores. */
final class ContactListMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_loose_fields_become_contacts_and_the_reverse_restores_the_values(): void
    {
        $migration = require database_path('migrations/2027_01_01_000001_replace_contact_fields_with_contact_lists.php');
        $migration->down();

        $account = DB::table('clients')->insertGetId([
            'name' => 'Conta', 'code' => 'conta', 'active' => true, 'email' => 'Conta@Example.test',
            'details' => json_encode([
                'trade_name' => 'Marca', 'phone' => '7734210000', 'whatsapp' => null,
                'additional_phones' => ['7734210001'], 'additional_emails' => [],
            ]),
        ]);
        $legacy = DB::table('clients')->insertGetId([
            'name' => 'Antiga', 'code' => 'antiga', 'active' => true,
            'details' => json_encode(['phones' => [
                ['type' => 'phone', 'number' => '(77) 3421-0002'], ['type' => 'whatsapp', 'number' => '77999990000'],
            ]]),
        ]);
        $empty = DB::table('clients')->insertGetId(['name' => 'Vazia', 'code' => 'vazia', 'active' => true, 'details' => null]);
        $person = DB::table('people')->insertGetId([
            'name' => 'Maria', 'account_id' => $account, 'phone' => '7733330000', 'whatsapp' => '77988880000',
            'email' => 'maria@example.test', 'additional_phones' => '["7733330000","ramal 12"]',
            'additional_emails' => '["cobranca@example.test"]',
        ]);

        $migration->up();

        $details = json_decode(DB::table('clients')->find($account)->details, true);
        $this->assertSame('Marca', $details['trade_name']);
        $this->assertSame(['trade_name', 'contacts'], array_keys($details));
        $this->assertSame(['7734210000', '7734210001', 'conta@example.test'], array_column($details['contacts'], 'value'));
        $this->assertSame(
            $this->contacts(phone: '7734210002', whatsapp: '77999990000'),
            json_decode(DB::table('clients')->find($legacy)->details, true)['contacts'],
        );
        $this->assertNull(DB::table('clients')->find($empty)->details);

        $row = DB::table('people')->find($person);
        $contacts = json_decode($row->contacts, true);
        $this->assertSame('maria@example.test', $row->email);
        $this->assertSame(
            ['7733330000', 'ramal12', '77988880000', 'maria@example.test', 'cobranca@example.test'],
            array_column($contacts, 'value'),
        );
        $this->assertSame($this->contacts(phone: '7733330000')[0], $contacts[0]);
        $this->assertFalse(Schema::hasColumn('people', 'phone'));
        $this->assertFalse(Schema::hasColumn('establishments', 'additional_emails'));

        $migration->down();

        $row = DB::table('people')->find($person);
        $this->assertSame(['7733330000', '77988880000', 'maria@example.test'], [$row->phone, $row->whatsapp, $row->email]);
        $this->assertSame(['cobranca@example.test'], json_decode($row->additional_emails, true));
        $this->assertSame('conta@example.test', DB::table('clients')->find($account)->email);

        $migration->up();
    }
}
