<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Contracts;

/**
 * Uso de classificações e unidades por outros módulos. Cada módulo que as referenciar registra uma implementação com a
 * tag `classification.usage`. Em uso, uma classificação não muda de natureza nem é excluída.
 */
interface ClassificationUsage
{
    public function usesReference(int $accountId, int $referenceId): bool;

    public function usesUnit(int $accountId, string $unitCode): bool;

    /** Motivo que impede inativar a classificação, como um parâmetro que aponta para ela, ou nulo. */
    public function deactivationBlock(int $accountId, int $referenceId): ?string;
}
