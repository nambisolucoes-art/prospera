<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Banks;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\ValueObjects\BankCatalogFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Carga do catálogo oficial por ISPB, pelo painel da plataforma ou por comando. Nunca toca nos bancos próprios das contas.
 * Quem chama autoriza.
 */
final readonly class SyncBankCatalogAction
{
    /** @return array{created:int,updated:int,missing:int} */
    public function execute(string $contents): array
    {
        $rows = BankCatalogFile::parse($contents);

        return AuditLog::transaction(function () use ($rows): array {
            $known = DB::table('banks')->whereNull('account_id')->lockForUpdate()->get()->keyBy('ispb');
            $listed = $known->where('source_status', 'listed')->count();
            if (count($rows) < $listed * 0.8) {
                throw ValidationException::withMessages(['file' => 'O arquivo tem bem menos bancos que a última atualização.']);
            }

            $now = now();
            $created = 0;
            $updated = 0;
            foreach ($rows as $ispb => $row) {
                $values = [...$row, 'source_status' => 'listed', 'active' => true];
                $current = $known->get($ispb);
                if ($current === null) {
                    DB::table('banks')->insert([
                        ...$values, 'account_id' => null, 'ispb' => $ispb, 'source' => 'bcb',
                        'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $created++;

                    continue;
                }
                $changed = $current->name !== $row['name'] || $current->short_name !== $row['short_name']
                    || $current->code !== $row['code'] || $current->source_status !== 'listed' || ! $current->active;
                DB::table('banks')->where('id', $current->id)
                    ->update([...$values, 'last_seen_at' => $now, ...($changed ? ['updated_at' => $now] : [])]);
                $updated += $changed ? 1 : 0;
            }

            // Quem saiu da fonte some dos cadastros novos e continua nas contas existentes.
            $missing = DB::table('banks')->whereNull('account_id')->where('source_status', 'listed')
                ->whereNotIn('ispb', array_map(strval(...), array_keys($rows)))
                ->update(['source_status' => 'missing', 'active' => false, 'updated_at' => $now]);

            if ($created + $updated + $missing > 0) {
                AuditLog::record('bank-catalog', 0, null, 'catalog-synchronized', 'Catálogo de bancos', [
                    'created' => ['label' => 'Incluídos', 'before' => null, 'after' => (string) $created],
                    'updated' => ['label' => 'Atualizados', 'before' => null, 'after' => (string) $updated],
                    'missing' => ['label' => 'Fora da lista', 'before' => null, 'after' => (string) $missing],
                ]);
            }

            return ['created' => $created, 'updated' => $updated, 'missing' => $missing];
        });
    }
}
