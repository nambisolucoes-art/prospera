<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Data\CorporateCards\RescheduleCorporatePurchaseData;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Ajustar agenda: muda fechamento, vencimento e valor das parcelas ainda não faturadas, sem mudar a soma. */
final readonly class RescheduleCorporatePurchaseAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private LockFinancialResourcesAction $lock,
    ) {}

    public function execute(RescheduleCorporatePurchaseData $data, AccessNode $node, int $purchaseId): void
    {
        Gate::authorize('account.card-bills.reschedule', $node);

        AuditLog::transaction(function () use ($data, $node, $purchaseId): void {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $find = static fn (): ?\stdClass => DB::table('corporate_card_purchases as purchase')
                ->join('corporate_cards as card', 'card.id', '=', 'purchase.card_id')->where('purchase.company_id', $context->companyId)
                ->where('purchase.id', $purchaseId)->first(['purchase.*', 'card.financial_account_id']);
            $purchase = $find();
            abort_if($purchase === null, 404);
            $this->lock->execute($context, [], [(int) $purchase->financial_account_id]);
            $purchase = $find();
            abort_if($purchase === null, 404);
            if ((int) $purchase->version !== $data->version) {
                throw new ConflictHttpException('A agenda mudou depois que você a abriu. Carregue a versão atual para continuar.');
            }
            if ($purchase->reversal_operation_id !== null) {
                throw ValidationException::withMessages(['_form' => 'Esta compra foi estornada.']);
            }
            $saved = CorporateChargeQuery::open()->where('charge.purchase_id', $purchaseId)->where('charge.direction', 'charge')
                ->where('charge.cancelled_amount', 0)->orderBy('charge.sequence')->get(['charge.*']);
            if ($saved->pluck('id')->map(intval(...))->all() !== array_map(intval(...), array_column($data->schedule, 'id'))) {
                throw ValidationException::withMessages([
                    '_form' => 'As parcelas a faturar mudaram. Feche e abra de novo para ver a agenda atual.',
                ]);
            }
            $rows = CorporateCardCycle::edited(
                $data->schedule,
                Money::sum($saved->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all()),
                CarbonImmutable::parse($purchase->purchased_on),
                'schedule',
            );
            $before = array_values($saved->map(static fn (\stdClass $row): array => [
                'sequence' => (int) $row->sequence, 'closing_on' => substr((string) $row->closing_on, 0, 10),
                'due_on' => substr((string) $row->due_on, 0, 10), 'amount' => Money::of($row->amount)->decimal(),
            ])->all());
            $after = [];
            foreach ($rows as $index => $row) {
                $after[] = [
                    'sequence' => $before[$index]['sequence'], 'closing_on' => $row['closing_on']->toDateString(),
                    'due_on' => $row['due_on']->toDateString(), 'amount' => $row['amount']->decimal(),
                ];
            }
            if ($before === $after) {
                throw ValidationException::withMessages(['_form' => 'Nada mudou na agenda.']);
            }
            foreach ($after as $index => $row) {
                unset($row['sequence']);
                DB::table('corporate_card_charges')->where('id', $saved->values()[$index]->id)->update($row);
            }
            DB::table('corporate_card_charge_revisions')->insert([
                'purchase_id' => $purchaseId, 'account_id' => $context->accountId, 'company_id' => $context->companyId,
                'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($after, JSON_THROW_ON_ERROR),
                'reason' => $data->reason, 'user_id' => Auth::id(), 'created_at' => now(),
            ]);
            DB::table('corporate_card_purchases')->where('id', $purchaseId)
                ->update(['version' => $data->version + 1, 'updated_at' => now()]);
            AuditLog::record('corporate-purchase', $purchaseId, $context->accountId, 'schedule-adjusted', 'Compra no '.$purchase->card_name, [
                'schedule' => ['label' => 'Agenda', 'before' => self::describe($before), 'after' => self::describe($after)],
                'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
            ], $context->companyId);
        });
    }

    /**
     * @param  list<array{sequence:int,closing_on:string,due_on:string,amount:string}>  $rows
     * @return list<string>
     */
    private static function describe(array $rows): array
    {
        $date = static fn (string $value): string => CarbonImmutable::parse($value)->format('d/m/Y');

        return array_map(static fn (array $row): string => $row['sequence'].': fecha '.$date($row['closing_on'])
            .', vence '.$date($row['due_on']).', '.Money::of($row['amount'])->formatted(), $rows);
    }
}
