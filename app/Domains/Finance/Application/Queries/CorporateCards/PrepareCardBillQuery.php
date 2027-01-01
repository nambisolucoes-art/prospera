<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** O que pode entrar na próxima fatura de um cartão e as datas sugeridas para fechá-la. */
final readonly class PrepareCardBillQuery
{
    /** @return array<string,mixed> */
    public function execute(FinanceContext $context, int $cardId, ?string $cycle): array
    {
        $today = $context->today->toDateString();
        $card = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('id', $cardId)->first();
        abort_if($card === null, 404);
        $rows = CorporateChargeQuery::withStatus(ListCardChargesQuery::withOrigin(CorporateChargeQuery::open())
            ->where('charge.card_id', $cardId)->select(ListCardChargesQuery::columns()))
            ->orderBy('charge.closing_on')->orderBy('purchase.purchased_on')->orderBy('charge.id')->get();
        $cycles = $rows->map(static fn (\stdClass $row): string => substr((string) $row->closing_on, 0, 10))->unique()->values();
        // Sem escolha, o último ciclo que já fechou, ou o primeiro que vem.
        $cycle ??= $cycles->last(static fn (string $date): bool => $date <= $today) ?? $cycles->first() ?? $today;
        $closed = min($cycle, $today);
        $due = $rows->first(static fn (\stdClass $row): bool => substr((string) $row->closing_on, 0, 10) === $cycle)?->due_on;
        $due = $due !== null ? substr((string) $due, 0, 10)
            : (new CorporateCardCycle((int) $card->closing_day, (int) $card->due_day))->dueFor(CarbonImmutable::parse($cycle))->toDateString();

        return [
            'card_id' => (string) $card->id, 'card' => CorporateCard::title($card->name, $card->last_digits), 'cycle_on' => $cycle,
            'cycles' => $cycles->all(), 'closed_on' => $closed, 'due_on' => max($due, $closed), 'reference_month' => substr($due, 0, 7),
            'description' => $card->bill_description,
            'charges' => $rows->map(static fn (\stdClass $row): array => [
                ...ListCardChargesQuery::present($row, $today),
                'selected' => substr((string) $row->closing_on, 0, 10) <= $cycle && substr((string) $row->posted_on, 0, 10) <= $closed,
            ])->all(),
        ];
    }
}
