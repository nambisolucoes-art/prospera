<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fundações do financeiro (plano 005, F1): empresa principal da conta, finalidade técnica e unidades padrão. */
return new class extends Migration
{
    private const UNITS = [
        'UN' => 'Unidade', 'KG' => 'Quilograma', 'G' => 'Grama', 'L' => 'Litro',
        'M' => 'Metro', 'H' => 'Hora', 'MES' => 'Mês', 'SERV' => 'Serviço',
    ];

    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->boolean('is_primary')->default(false);
        });

        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->string('purpose', 20)->nullable();
            $table->unique(['account_id', 'purpose']);
        });

        DB::table('clients')->select(['id', 'document'])->chunkById(200, function ($accounts): void {
            foreach ($accounts as $account) {
                $this->markPrimaryCompany($account->id, $account->document);
                $this->markCashReference($account->id);
                $this->createMissingUnits($account->id);
            }
        });

        DB::statement('CREATE UNIQUE INDEX companies_account_id_primary_unique ON companies (account_id) WHERE is_primary');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE companies ADD CONSTRAINT companies_primary_active_check CHECK (NOT is_primary OR active)',
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE companies DROP CONSTRAINT companies_primary_active_check');
        }
        DB::statement('DROP INDEX companies_account_id_primary_unique');

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('is_primary');
        });

        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->dropUnique(['account_id', 'purpose']);
            $table->dropColumn('purpose');
        });
    }

    /** Uma empresa ativa, ou a única com o documento do contratante. Na dúvida, ninguém: fica a pendência. */
    private function markPrimaryCompany(int $accountId, ?string $document): void
    {
        $active = DB::table('companies')->where('account_id', $accountId)->where('active', true)
            ->get(['id', 'tax_root', 'individual_document']);
        $matching = $active->filter(fn ($company): bool => filled($document)
            && ($company->individual_document === $document
                || (strlen($document) === 14 && $company->tax_root === substr($document, 0, 8))));
        $primary = $active->count() === 1 ? $active->first() : ($matching->count() === 1 ? $matching->first() : null);

        if ($primary !== null) {
            DB::table('companies')->where('id', $primary->id)->update(['is_primary' => true]);
        }
    }

    /** Reconhece a linha Caixa do modelo pela estrutura inteira acima dela, com a raiz protegida. */
    private function markCashReference(int $accountId): void
    {
        $chain = DB::table('item_financial_references')->where('account_id', $accountId)->where('kind', 'plan')
            ->whereIn('code', ['1', '1.1', '1.1.1', '1.1.1.1'])->orderBy('code')->get();

        $signature = $chain->map(fn ($row): array => [
            $row->code, $row->name, $row->nature, (bool) $row->analytical, (bool) $row->protected_root,
        ])->all();

        if ($signature === [
            ['1', 'ATIVO', 'asset', false, true],
            ['1.1', 'Ativo Circulante', 'asset', false, false],
            ['1.1.1', 'Disponibilidades', 'asset', false, false],
            ['1.1.1.1', 'Caixa', 'asset', true, false],
        ]) {
            DB::table('item_financial_references')->where('id', $chain->last()->id)->update(['purpose' => 'cash']);
        }
    }

    private function createMissingUnits(int $accountId): void
    {
        if (DB::table('item_units')->where('account_id', $accountId)->exists()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach (self::UNITS as $code => $name) {
            $rows[] = [
                'account_id' => $accountId, 'code' => $code, 'abbreviation' => $code,
                'name' => $name, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('item_units')->insert($rows);
    }
};
