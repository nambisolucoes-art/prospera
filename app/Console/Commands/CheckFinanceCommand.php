<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Finance\Application\Queries\ListFinancialViolationsQuery;
use Illuminate\Console\Command;

final class CheckFinanceCommand extends Command
{
    protected $signature = 'finance:check';

    protected $description = 'Confere a integridade das operações financeiras. Só relata, nunca corrige';

    public function handle(ListFinancialViolationsQuery $violations): int
    {
        $found = $violations->execute();
        foreach ($found as $violation) {
            $this->error($violation);
        }
        if ($found === []) {
            $this->info('Financeiro validado: nenhuma divergência encontrada.');
        }

        return $found === [] ? self::SUCCESS : self::FAILURE;
    }
}
