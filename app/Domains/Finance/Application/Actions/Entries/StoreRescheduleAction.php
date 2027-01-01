<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Grava a linha do histórico e o vencimento vigente. Interna: quem chama valida, trava e autoriza. */
final readonly class StoreRescheduleAction
{
    /** @param 'reschedule'|'correction'|'undo' $kind */
    public function execute(
        FinancialEntry $entry,
        \stdClass $installment,
        string $kind,
        string $dueOn,
        string $reason,
        ?int $undoesId = null,
    ): void {
        $previous = substr((string) $installment->due_on, 0, 10);
        DB::table('financial_installment_reschedules')->insert([
            'installment_id' => $installment->id, 'account_id' => $entry->account_id,
            'sequence' => 1 + (int) DB::table('financial_installment_reschedules')
                ->where('installment_id', $installment->id)->max('sequence'),
            'kind' => $kind, 'previous_due_on' => $previous, 'new_due_on' => $dueOn,
            'balance' => Money::of($installment->amount)->minus(Money::of($installment->settled_amount))->decimal(),
            'reason' => $reason, 'undoes_id' => $undoesId, 'user_id' => Auth::id(), 'created_at' => now(),
            'last_settlement_id' => self::lastSettlement((int) $installment->id),
        ]);
        DB::table('financial_installments')->where('id', $installment->id)->update(['due_on' => $dueOn, 'changed_at' => now()]);

        $entry->version++;
        $entry->saveOrFail();
        $date = static fn (string $value): string => date('d/m/Y', (int) strtotime($value));
        $event = ['reschedule' => 'rescheduled', 'correction' => 'due-date-corrected', 'undo' => 'reschedule-undone'][$kind];
        AuditLog::record('financial-entry', $entry->id, $entry->account_id, $event, $entry->auditLabel(), [
            'due_on' => [
                'label' => 'Vencimento da parcela '.$installment->sequence, 'before' => $date($previous), 'after' => $date($dueOn),
            ],
            'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
        ], $entry->company_id);
    }

    public static function lastSettlement(int $installmentId): ?int
    {
        $id = DB::table('financial_settlement_installments')->where('installment_id', $installmentId)->max('id');

        return $id === null ? null : (int) $id;
    }
}
