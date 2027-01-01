<?php

declare(strict_types=1);

namespace App\Domains\Organization\Domain\Contracts;

use App\Domains\Organization\Domain\Models\Company;

/** Módulos cujos registros têm a empresa principal como responsável. Registre com a tag `primary-company.usage`. */
interface PrimaryCompanyUsage
{
    /** Recusa a troca, com exceção de domínio, quando ela mudaria a responsável por fatos já registrados. */
    public function ensureReplaceable(Company $current): void;

    /** Move para a nova principal o que acompanha a marca. Recebe nulo quando a conta ainda não tinha principal. */
    public function primaryChanged(?Company $previous, Company $current): void;
}
