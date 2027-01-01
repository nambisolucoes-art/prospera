<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Contracts;

/** O que impede inativar ou excluir uma conta financeira. Registre com a tag `finance.account-dependency`. */
interface FinancialAccountDependency
{
    /** Pendência em minúsculas, para compor a frase da recusa, ou nulo. */
    public function deactivationBlock(int $financialAccountId): ?string;
}
