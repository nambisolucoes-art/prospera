<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Enums\CorporateChargeStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Compras no cartão da empresa com parcelas, créditos e ajustes de agenda, para o histórico e a devolução. */
final readonly class CorporatePurchaseDetailsQuery
{
    /**
     * @param  Collection<array-key,mixed>  $paymentIds
     * @return array<array-key,array<string,mixed>> Pela forma
     */
    public function execute(FinanceContext $context, Collection $paymentIds): array
    {
        $purchases = DB::table('corporate_card_purchases')->whereIn('payment_id', $paymentIds)->pluck('payment_id', 'id');
        $details = $this->byPurchase($context, $purchases->keys());

        return $purchases->mapWithKeys(static fn ($paymentId, $id): array => [$paymentId => $details[$id]])->all();
    }

    /**
     * @param  Collection<array-key,mixed>  $ids
     * @return array<array-key,array<string,mixed>> Pela compra
     */
    public function byPurchase(FinanceContext $context, Collection $ids): array
    {
        $today = $context->today->toDateString();
        $purchases = DB::table('corporate_card_purchases')->where('company_id', $context->companyId)->whereIn('id', $ids)
            ->orderBy('id')->get();
        $charges = CorporateChargeQuery::withStatus(CorporateChargeQuery::base()->whereIn('charge.purchase_id', $purchases->pluck('id'))
            ->select('charge.*'))->orderBy('charge.direction')->orderBy('charge.sequence')->get()->groupBy('purchase_id');
        $revisions = DB::table('corporate_card_charge_revisions as revision')->join('users', 'users.id', '=', 'revision.user_id')
            ->whereIn('revision.purchase_id', $purchases->pluck('id'))->orderBy('revision.id')
            ->get(['revision.*', 'users.name as user'])->groupBy('purchase_id');

        return $purchases->keyBy('id')->map(static fn (\stdClass $row): array => [
            'id' => $row->id, 'version' => $row->version, 'card_id' => (string) $row->card_id, 'card' => $row->card_name,
            'purchased_on' => substr((string) $row->purchased_on, 0, 10), 'installments' => $row->installments, 'total' => $row->total,
            'closing_day' => $row->closing_day, 'due_day' => $row->due_day,
            'charges' => $charges->get($row->id, collect())->where('direction', 'charge')
                ->map(static fn (\stdClass $charge): array => self::charge($charge, $today))->values()->all(),
            'credits' => $charges->get($row->id, collect())->where('direction', 'credit')
                ->map(static fn (\stdClass $charge): array => self::charge($charge, $today))->values()->all(),
            'revisions' => $revisions->get($row->id, collect())->map(static fn (\stdClass $revision): array => [
                'id' => $revision->id, 'at' => $revision->created_at, 'user' => $revision->user, 'reason' => $revision->reason,
                'before' => json_decode((string) $revision->before, true), 'after' => json_decode((string) $revision->after, true),
            ])->values()->all(),
        ])->all();
    }

    /** @return array<string,mixed> */
    private static function charge(\stdClass $row, string $today): array
    {
        $status = CorporateChargeQuery::status($row, $today);
        $open = in_array($status, [CorporateChargeStatus::Planned, CorporateChargeStatus::Unbilled], true);

        return [
            'id' => $row->id, 'sequence' => $row->sequence, 'closing_on' => substr((string) $row->closing_on, 0, 10),
            'due_on' => substr((string) $row->due_on, 0, 10), 'amount' => $row->amount, 'cancelled' => $row->cancelled_amount,
            'open' => $open ? Money::of($row->amount)->minus(Money::of($row->cancelled_amount))->decimal() : '0.00',
            'status' => $status->value, 'bill_id' => $row->bill_id,
            'bill' => $row->bill_reference === null ? null : CorporateChargeQuery::month($row->bill_reference),
        ];
    }
}
