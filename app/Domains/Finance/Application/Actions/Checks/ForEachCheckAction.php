<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Finance\Domain\Models\FinancialCheck;
use Closure;
use Illuminate\Validation\ValidationException;

/** Repete um passo em cada cheque do lote e junta as recusas em `checks.{índice}`. Ou todos passam, ou nenhum. Interna. */
final readonly class ForEachCheckAction
{
    /** Valem para o lote inteiro: uma recusa basta. */
    private const SHARED = ['acknowledged', 'effective_on', 'financial_account_id'];

    /**
     * @param  list<FinancialCheck>  $checks
     * @param  Closure(FinancialCheck): list<int>  $work  Devolve as operações registradas
     * @return list<int>
     */
    public function execute(array $checks, Closure $work): array
    {
        $operations = [];
        $errors = [];
        foreach ($checks as $index => $check) {
            try {
                array_push($operations, ...$work($check));
            } catch (ValidationException $exception) {
                if (array_intersect(array_keys($exception->errors()), self::SHARED) !== []) {
                    throw $exception;
                }
                $errors["checks.{$index}"] = $exception->getMessage();
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $operations;
    }
}
