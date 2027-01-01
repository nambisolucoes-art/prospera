<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Agenda dos repasses de uma venda no cartão: datas, brutos e taxa prevista (plano 005, 8.2 e 8.3). */
final class CardSchedule
{
    public static function advance(CarbonImmutable $from, string $unit, int $count): CarbonImmutable
    {
        return $unit === 'months' ? $from->addMonthsNoOverflow($count) : $from->addDays($count);
    }

    /**
     * Calcula sempre pela primeira data: 29/11, 29/12, 29/01, 28/02.
     *
     * @return list<CarbonImmutable>
     */
    public static function dates(CarbonImmutable $first, string $unit, int $count, int $installments): array
    {
        return array_map(
            static fn (int $position): CarbonImmutable => self::advance($first, $unit, $count * $position),
            range(0, $installments - 1),
        );
    }

    /**
     * Agenda digitada pelo operador: soma exata, datas em ordem e nunca antes da venda.
     *
     * @param  list<array<string,mixed>>  $schedule
     * @return list<array{due_on:CarbonImmutable,amount:Money}>
     */
    public static function edited(array $schedule, Money $amount, CarbonImmutable $soldOn, string $field): array
    {
        $errors = [];
        $previous = $soldOn;
        $rows = [];
        foreach ($schedule as $index => $row) {
            $date = CarbonImmutable::parse($row['due_on']);
            $share = Money::of($row['amount']);
            if ($date->toDateString() < $previous->toDateString()) {
                $errors["{$field}.{$index}.due_on"] = $index === 0
                    ? 'O repasse não pode ser anterior à venda.' : 'Use uma data igual ou posterior à do repasse anterior.';
            }
            if (! $share->isPositive()) {
                $errors["{$field}.{$index}.amount"] = 'Informe um valor maior que zero.';
            }
            $previous = $date;
            $rows[] = ['due_on' => $date, 'amount' => $share];
        }
        $difference = $amount->minus(Money::sum(array_column($rows, 'amount')));
        if (! $difference->isZero()) {
            $errors[$field] = $difference->isPositive() ? 'Faltam '.$difference->formatted().' nos repasses.'
                : 'Os repasses passam '.$difference->negated()->formatted().' do valor da venda.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    /**
     * Percentual sobre o total, arredondado uma vez e distribuído pelo maior resto.
     *
     * @param  list<Money>  $amounts
     * @return list<array{fee:Money,fixed:Money}>|null Nulo quando a taxa não cabe
     */
    public static function fees(array $amounts, int $basisPoints, Money $fixed): ?array
    {
        return self::distribute($amounts, Money::sum($amounts)->percentage($basisPoints), $fixed);
    }

    /**
     * A taxa fixa entra uma vez, no primeiro repasse em que couber.
     *
     * @param  list<Money>  $amounts
     * @return list<array{fee:Money,fixed:Money}>|null
     */
    public static function distribute(array $amounts, Money $percentage, Money $fixed): ?array
    {
        $shares = $percentage->allocate(array_map(static fn (Money $amount): int => $amount->cents, $amounts));
        $rows = [];
        foreach ($amounts as $index => $amount) {
            $part = Money::zero();
            if ($fixed->isPositive() && $shares[$index]->cents + $fixed->cents <= $amount->cents) {
                $part = $fixed;
                $fixed = Money::zero();
            }
            $rows[] = ['fee' => $shares[$index]->plus($part), 'fixed' => $part];
        }

        return $fixed->isZero() ? $rows : null;
    }
}
