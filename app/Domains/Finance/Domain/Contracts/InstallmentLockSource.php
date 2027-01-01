<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Contracts;

/** Boleto, conciliação e afins bloqueiam parcelas por aqui. Registre com a tag `finance.installment-lock`. */
interface InstallmentLockSource
{
    /**
     * @param  list<int>  $installmentIds
     * @return array<int,string> Parcela => motivo legível
     */
    public function reasons(array $installmentIds): array;
}
