<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Finance\Domain\Enums\CardModality;
use App\Domains\Finance\Domain\ValueObjects\CardSale;
use App\Domains\Finance\Domain\ValueObjects\CardSchedule;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Monta e confere a venda no cartão, para simular e para gravar. Interna: nada é gravado aqui. */
final readonly class PrepareCardSaleAction
{
    /** @param array<string,mixed> $card Campos `card` da linha da baixa */
    public function execute(FinanceContext $context, array $card, Money $amount, CarbonImmutable $on, string $field): CardSale
    {
        $terminal = DB::table('card_terminals')->where('company_id', $context->companyId)->where('active', true)
            ->where('id', (int) ($card['terminal_id'] ?? 0))->first();
        $modality = CardModality::tryFrom((string) ($card['modality'] ?? ''));
        $errors = [
            ...($terminal === null ? [$field.'.terminal_id' => 'Selecione uma maquineta ativa.'] : []),
            ...($modality === null ? [$field.'.modality' => 'Selecione a modalidade do cartão.'] : []),
        ];
        if ($terminal === null || $modality === null) {
            throw ValidationException::withMessages($errors);
        }

        $installments = $modality === CardModality::Installments ? (int) ($card['installments'] ?? 0) : 1;
        $rate = DB::table('card_terminal_rates')->where('terminal_id', $terminal->id)->where('modality', $modality->value)
            ->where('installments_from', '<=', $installments)->where('installments_to', '>=', $installments)->value('basis_points');
        if ($modality === CardModality::Installments
            && ($installments < 2 || $installments > CardModality::MAX_INSTALLMENTS || ($terminal->fees_enabled && $rate === null))) {
            throw ValidationException::withMessages([
                $field.'.installments' => 'Informe de 2 a '.self::limit($terminal).' parcelas.',
            ]);
        }

        $rows = $this->rows($terminal, $modality, $card, $installments, $amount, $on, $field);
        $fees = CardSchedule::fees(array_column($rows, 'amount'), (int) $rate, Money::of($terminal->fixed_fee));
        if ($fees === null) {
            throw ValidationException::withMessages([
                $field.'.terminal_id' => 'A taxa fixa, de '.Money::of($terminal->fixed_fee)->formatted().', não cabe em nenhum repasse.',
            ]);
        }

        return new CardSale(
            terminal: $terminal,
            modality: $modality,
            amount: $amount,
            soldOn: $on,
            basisPoints: (int) $rate,
            fixedFee: Money::of($terminal->fixed_fee),
            rows: array_map(static fn (array $row, array $fee): array => [...$row, ...$fee], $rows, $fees),
        );
    }

    /** Maior quantidade de parcelas com taxa cadastrada. */
    public static function limit(\stdClass $terminal): int
    {
        return ! $terminal->fees_enabled ? CardModality::MAX_INSTALLMENTS : (int) DB::table('card_terminal_rates')
            ->where('terminal_id', $terminal->id)->where('modality', CardModality::Installments->value)->max('installments_to');
    }

    /**
     * @param  array<string,mixed>  $card
     * @return list<array{due_on:CarbonImmutable,amount:Money}>
     */
    private function rows(
        \stdClass $terminal,
        CardModality $modality,
        array $card,
        int $installments,
        Money $amount,
        CarbonImmutable $on,
        string $field,
    ): array {
        $first = match (true) {
            isset($card['first_on']) => CarbonImmutable::parse($card['first_on']),
            $modality === CardModality::Debit => $on->addDays((int) $terminal->debit_days),
            default => CardSchedule::advance($on, $terminal->first_unit, (int) $terminal->first_count),
        };
        if ($first->toDateString() < $on->toDateString()) {
            throw ValidationException::withMessages([$field.'.first_on' => 'O repasse não pode ser anterior à venda.']);
        }
        $schedule = array_values($card['schedule'] ?? []);
        if ($schedule === []) {
            if ($amount->cents < $installments) {
                throw ValidationException::withMessages([
                    $field.'.'.($installments > 1 ? 'installments' : 'terminal_id') => 'O valor é pequeno demais para esta quantidade de parcelas.',
                ]);
            }
            $shares = $amount->split($installments);

            $rows = [];
            foreach (CardSchedule::dates($first, $terminal->next_unit, (int) $terminal->next_count, $installments) as $index => $date) {
                $rows[] = ['due_on' => $date, 'amount' => $shares[$index]];
            }

            return $rows;
        }
        if (count($schedule) !== $installments) {
            throw ValidationException::withMessages([$field.'.schedule' => "Informe {$installments} repasses."]);
        }

        return CardSchedule::edited($schedule, $amount, $on, $field.'.schedule');
    }
}
