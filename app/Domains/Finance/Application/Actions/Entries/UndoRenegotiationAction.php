<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Entries\UndoRenegotiationData;
use App\Domains\Finance\Application\Queries\Entries\EntryRenegotiationQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Desfaz uma renegociação: cancela o título gerado e devolve o saldo ao original. As baixas não são tocadas. */
final readonly class UndoRenegotiationAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private EntryRenegotiationQuery $renegotiation,
    ) {}

    /** @return array<string,mixed> */
    public function execute(UndoRenegotiationData $data, AccessNode $node, EntryDirection $direction, int $entryId, int $renegotiationId): array
    {
        $this->authorize->execute($direction, 'reschedule', $node);
        $payload = ['entry' => $entryId, 'renegotiation' => $renegotiationId, 'reason' => $data->reason, 'version' => $data->version];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'undo-renegotiation', $payload,
            function () use ($data, $node, $direction, $entryId, $renegotiationId): array {
                $context = $this->findContext->require($node->accountId);
                // O original é travado antes do gerado, como na renegociação.
                $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
                $row = DB::table('financial_renegotiations')->where('company_id', $context->companyId)->where('original_entry_id', $entry->id)
                    ->where('id', $renegotiationId)->lockForUpdate()->first();
                abort_if($row === null, 404);
                if ($row->undone_at !== null) {
                    throw ValidationException::withMessages(['_form' => 'Esta renegociação já foi estornada.']);
                }
                $generated = FinancialEntry::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail((int) $row->generated_entry_id);
                $impediment = $this->renegotiation->impediment($generated);
                if ($impediment !== null) {
                    throw ValidationException::withMessages(['_form' => $impediment]);
                }
                $this->assertPeriodOpen->execute($context, $generated->issued_on, '_form');

                foreach (DB::table('financial_renegotiation_installments')->where('renegotiation_id', $row->id)->pluck('installment_id') as $id) {
                    DB::table('financial_installments')->where('id', $id)->update(['renegotiated_amount' => 0]);
                }
                DB::table('financial_renegotiations')->where('id', $row->id)
                    ->update(['undone_at' => now(), 'undone_by' => Auth::id(), 'undo_reason' => $data->reason]);
                $generated->cancel(mb_substr('Renegociação estornada: '.$data->reason, 0, 500), (int) Auth::id());
                $generated->saveOrFail();
                $generated->bringToTop();
                $entry->version++;
                $entry->saveOrFail();
                $entry->bringToTop();
                AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'renegotiation-undone', $entry->auditLabel(), [
                    'generated' => ['label' => 'Lançamento cancelado', 'before' => null, 'after' => (string) $generated->number],
                    'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
                ], $entry->company_id);

                return ['entry_id' => $entry->id, 'number' => $entry->number, 'generated_number' => $generated->number];
            });
    }
}
