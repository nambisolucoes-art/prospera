<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Fechamentos e vencimentos de um cartão da empresa (plano 005, seção 9.3). */
final readonly class CorporateCardCycle
{
    public function __construct(public int $closingDay, public int $dueDay) {}

    /** Primeiro fechamento depois da data: a compra feita no dia do fechamento vai para a fatura seguinte. */
    public function closingAfter(CarbonImmutable $date): CarbonImmutable
    {
        $closing = self::day($date, $this->closingDay, 0);

        return $closing->toDateString() > $date->toDateString() ? $closing : self::day($date, $this->closingDay, 1);
    }

    public function dueFor(CarbonImmutable $closing): CarbonImmutable
    {
        $due = self::day($closing, $this->dueDay, $this->dueDay > $this->closingDay ? 0 : 1);

        return $due->toDateString() < $closing->toDateString() ? self::day($closing, $this->dueDay, 1) : $due;
    }

    /**
     * Cada mês parte do dia configurado, e não do mês anterior: 31/01, 28/02, 31/03.
     *
     * @return list<array{closing_on:CarbonImmutable,due_on:CarbonImmutable,amount:Money}>
     */
    public function schedule(CarbonImmutable $first, Money $amount, int $installments): array
    {
        $rows = [];
        foreach ($amount->split($installments) as $index => $share) {
            $closing = $index === 0 ? $first : self::day($first, $this->closingDay, $index);
            $rows[] = ['closing_on' => $closing, 'due_on' => $this->dueFor($closing), 'amount' => $share];
        }

        return $rows;
    }

    /**
     * Agenda digitada: soma exata, fechamentos em ordem, nunca antes da compra, e vencimento a partir do fechamento.
     *
     * @param  list<array<string,mixed>>  $schedule
     * @return list<array{closing_on:CarbonImmutable,due_on:CarbonImmutable,amount:Money}>
     */
    public static function edited(array $schedule, Money $amount, CarbonImmutable $purchasedOn, string $field): array
    {
        $errors = [];
        $rows = [];
        $previous = $purchasedOn->toDateString();
        foreach ($schedule as $index => $row) {
            $closing = CarbonImmutable::parse($row['closing_on']);
            $due = CarbonImmutable::parse($row['due_on']);
            $share = Money::of($row['amount']);
            if ($closing->toDateString() < $previous) {
                $errors["{$field}.{$index}.closing_on"] = $index === 0
                    ? 'O fechamento não pode ser anterior à compra.' : 'Use uma data igual ou posterior à da parcela anterior.';
            }
            if ($due->toDateString() < $closing->toDateString()) {
                $errors["{$field}.{$index}.due_on"] = 'O vencimento não pode ser anterior ao fechamento.';
            }
            if (! $share->isPositive()) {
                $errors["{$field}.{$index}.amount"] = 'Informe um valor maior que zero.';
            }
            $previous = $closing->toDateString();
            $rows[] = ['closing_on' => $closing, 'due_on' => $due, 'amount' => $share];
        }
        $difference = $amount->minus(Money::sum(array_column($rows, 'amount')));
        if (! $difference->isZero()) {
            $errors[$field] = $difference->isPositive() ? 'Faltam '.$difference->formatted().' nas parcelas do cartão.'
                : 'As parcelas do cartão passam '.$difference->negated()->formatted().' do valor da compra.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    private static function day(CarbonImmutable $month, int $day, int $ahead): CarbonImmutable
    {
        $start = $month->startOfMonth()->addMonthsNoOverflow($ahead);

        return $start->setDay(min($day, $start->daysInMonth));
    }
}
