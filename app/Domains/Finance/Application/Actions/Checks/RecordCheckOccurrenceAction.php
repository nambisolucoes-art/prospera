<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Grava o cheque na situação nova e a ocorrência que o levou até ela. Interna: quem chama autoriza e trava. */
final readonly class RecordCheckOccurrenceAction
{
    public function execute(
        FinancialCheck $check,
        CheckOccurrence $kind,
        ?CheckStatus $from,
        CarbonImmutable $on,
        ?int $operationId = null,
        ?int $fromAccountId = null,
        ?int $toAccountId = null,
        ?string $reason = null,
        ?string $reference = null,
    ): void {
        $check->saveOrFail();
        DB::table('financial_check_occurrences')->insert([
            'account_id' => $check->account_id, 'company_id' => $check->company_id, 'check_id' => $check->id,
            'kind' => $kind->value, 'from_status' => $from?->value, 'to_status' => $check->status->value,
            'effective_on' => $on->toDateString(), 'operation_id' => $operationId, 'from_account_id' => $fromAccountId,
            'to_account_id' => $toAccountId, 'reason' => $reason, 'reference' => $reference, 'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
        if ($reason !== null) {
            AuditLog::record('financial-check', $check->id, $check->account_id, 'check-'.$kind->value, 'Cheque '.$check->number, [
                'status' => ['label' => 'Situação', 'before' => $from?->label(), 'after' => $check->status->label()],
                'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
            ], $check->company_id);
        }
    }
}
