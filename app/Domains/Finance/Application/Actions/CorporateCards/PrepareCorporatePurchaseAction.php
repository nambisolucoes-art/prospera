<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Finance\Application\Queries\CorporateCards\CorporateCycleQuery;
use App\Domains\Finance\Domain\Enums\CardModality;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Finance\Domain\ValueObjects\CorporatePurchase;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Monta e confere a compra no cartão da empresa, para simular e para gravar. Interna: nada é gravado aqui. */
final readonly class PrepareCorporatePurchaseAction
{
    public function __construct(private CorporateCycleQuery $cycles) {}

    /** @param array<string,mixed> $input Campos `card` da linha da baixa */
    public function execute(
        FinanceContext $context,
        array $input,
        Money $amount,
        CarbonImmutable $on,
        string $field,
        bool $confirm = true,
    ): CorporatePurchase {
        $card = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('active', true)
            ->where('id', (int) ($input['corporate_card_id'] ?? 0))->first();
        if ($card === null) {
            throw ValidationException::withMessages([$field.'.corporate_card_id' => 'Selecione um cartão ativo da empresa.']);
        }
        $installments = (int) ($input['installments'] ?? 1);
        if ($installments < 1 || $installments > CardModality::MAX_INSTALLMENTS) {
            throw ValidationException::withMessages([
                $field.'.installments' => 'Informe de 1 a '.CardModality::MAX_INSTALLMENTS.' parcelas.',
            ]);
        }
        $purchase = new CorporatePurchase($card, $this->rows($card, $input, $installments, $amount, $on, $field));
        $sameDay = array_any($purchase->rows, static fn (array $row): bool => $row['closing_on']->toDateString()
            === $row['due_on']->toDateString());
        if ($confirm && $sameDay && ! (bool) ($input['same_day'] ?? false)) {
            throw ValidationException::withMessages([
                $field.'.same_day' => 'Há fatura que fecha e vence no mesmo dia. Confira as datas e confirme.',
            ]);
        }

        return $purchase;
    }

    /**
     * @param  array<string,mixed>  $input
     * @return list<array{closing_on:CarbonImmutable,due_on:CarbonImmutable,amount:Money}>
     */
    private function rows(
        \stdClass $card,
        array $input,
        int $installments,
        Money $amount,
        CarbonImmutable $on,
        string $field,
    ): array {
        $schedule = array_values($input['schedule'] ?? []);
        if ($schedule !== []) {
            if (count($schedule) !== $installments) {
                throw ValidationException::withMessages([$field.'.schedule' => "Informe {$installments} parcelas do cartão."]);
            }
            foreach ($schedule as $index => $row) {
                if (! isset($row['closing_on'])) {
                    throw ValidationException::withMessages(["{$field}.schedule.{$index}.closing_on" => 'Informe o fechamento.']);
                }
            }

            return CorporateCardCycle::edited($schedule, $amount, $on, $field.'.schedule');
        }
        if ($amount->cents < $installments) {
            throw ValidationException::withMessages([
                $field.'.installments' => 'O valor é pequeno demais para esta quantidade de parcelas.',
            ]);
        }
        $first = isset($input['first_on']) ? CarbonImmutable::parse($input['first_on']) : $this->cycles->execute($card, $on);
        if ($first->toDateString() < $on->toDateString()) {
            throw ValidationException::withMessages([$field.'.first_on' => 'O fechamento não pode ser anterior à compra.']);
        }

        return (new CorporateCardCycle((int) $card->closing_day, (int) $card->due_day))->schedule($first, $amount, $installments);
    }
}
