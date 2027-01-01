<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Finance\Application\Actions\Banks\SyncBankCatalogAction;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class SyncBanksCommand extends Command
{
    protected $signature = 'banks:sync {--file= : CSV de participantes do STR. Sem ele, usa o arquivo do repositório}';

    protected $description = 'Atualiza o catálogo de bancos pela lista de participantes do STR do Banco Central';

    public function handle(SyncBankCatalogAction $sync): int
    {
        $path = (string) ($this->option('file') ?: database_path('data/participantes-str.csv'));
        if (! is_file($path)) {
            $this->error('Arquivo não encontrado: '.$path);

            return self::FAILURE;
        }

        try {
            $report = $sync->execute((string) file_get_contents($path));
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Bancos: {$report['created']} incluídos, {$report['updated']} atualizados, "
            ."{$report['missing']} fora da lista.");

        return self::SUCCESS;
    }
}
