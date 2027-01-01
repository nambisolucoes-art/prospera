<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Contracts;

/** Uso dos cadastros financeiros por lançamentos, contas e cartões. Registre com a tag `finance.catalog-usage`. */
interface CatalogUsage
{
    /** @param 'receipt'|'payment' $side */
    public function usesPaymentMethod(int $accountId, int $methodId, string $side): bool;

    public function usesBank(int $accountId, int $bankId): bool;

    public function usesAccountType(int $accountId, int $typeId): bool;
}
