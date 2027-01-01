<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Finance\Application\Actions\Accounts\EnsureDefaultCashAccountAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PrepareFinanceCommand extends Command
{
    protected $signature = 'finance:prepare';

    protected $description = 'Cria o tipo Caixa e o Fundo Fixo nas contas com empresa principal. Pode ser repetido';

    public function handle(EnsureDefaultCashAccountAction $ensureDefaultCash): int
    {
        $primaries = DB::table('companies')->where('is_primary', true)->orderBy('account_id')->get(['id', 'account_id']);
        foreach ($primaries as $company) {
            $ensureDefaultCash->execute($company->account_id, $company->id);
        }
        $this->info($primaries->count().' conta(s) com o Fundo Fixo conferido.');

        $pending = DB::table('clients')->whereNotIn('id', $primaries->pluck('account_id'))->orderBy('id')->pluck('id');
        foreach ($pending as $id) {
            $this->warn("Conta #{$id}: sem empresa principal definida.");
        }

        return self::SUCCESS;
    }
}
