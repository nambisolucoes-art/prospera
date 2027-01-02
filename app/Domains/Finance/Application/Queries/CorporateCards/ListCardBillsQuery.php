<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Enums\CardBillStatus;
use App\Support\Money;

/** Uma fatura registrada, com o que já foi pago dela. */
final readonly class ListCardBillsQuery
{
    /** @return array<string,mixed> */
    public static function present(\stdClass $row, string $today): array
    {
        $total = Money::of($row->total);
        $paid = Money::of($row->paid);
        $closed = substr((string) $row->closed_on, 0, 10);
        $due = substr((string) $row->due_on, 0, 10);
        $status = CardBillStatus::of($total, $paid, $row->reopened_at !== null)->value;
        $open = in_array($status, ['closed', 'partial'], true) ? $total->minus($paid) : Money::zero();

        return [
            'key' => 'bill-'.$row->bill_id, 'id' => $row->bill_id,
            'card_id' => (string) $row->card_id, 'card' => $row->card_name,
            'reference' => CorporateChargeQuery::month($row->reference_month),
            'description' => $row->description, 'closed_on' => $closed, 'due_on' => $due, 'items' => (int) $row->items,
            'total' => $total->decimal(), 'paid' => $paid->decimal(), 'open' => $open->decimal(), 'status' => $status,
            'overdue' => $open->isPositive() && $due < $today,
        ];
    }
}
