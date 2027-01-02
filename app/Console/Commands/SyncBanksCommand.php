<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Finance\Application\Actions\Banks\SyncBankCatalogAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SyncBanksCommand extends Command
{
    protected $signature = 'banks:sync {--file= : CSV de participantes do STR. Sem ele, usa o arquivo do repositório}
        {--if-empty : Só carrega quando o catálogo ainda está vazio}';

    protected $description = 'Atualiza o catálogo de bancos pela lista de participantes do STR do Banco Central';

    public function handle(SyncBankCatalogAction $sync): int
    {
        // Na partida do servidor, o arquivo do repositório não pode desfazer uma lista mais nova enviada pela plataforma.
        if ($this->option('if-empty') && DB::table('banks')->whereNull('account_id')->exists()) {
            return self::SUCCESS;
        }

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
