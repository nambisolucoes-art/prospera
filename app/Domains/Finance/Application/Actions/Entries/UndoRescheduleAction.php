<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Entries\UndoRescheduleData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Volta ao vencimento anterior da última mudança, quando nada aconteceu na parcela depois dela. */
final readonly class UndoRescheduleAction
{
    /** @param iterable<InstallmentLockSource> $locks */
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private StoreRescheduleAction $store,
        #[Tag('finance.installment-lock')] private iterable $locks,
    ) {}

    public function execute(
        UndoRescheduleData $data,
        AccessNode $node,
        EntryDirection $direction,
        int $entryId,
        int $installmentId,
    ): void {
        $this->authorize->execute($direction, 'reschedule', $node);

        AuditLog::transaction(function () use ($data, $node, $direction, $entryId, $installmentId): void {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
            $entry->ensureActive();
            $installment = DB::table('financial_installments')->where('entry_id', $entry->id)->where('id', $installmentId)
                ->first();
            abort_if($installment === null, 404);
            $last = self::last($installmentId);
            if ($last === null) {
                throw ValidationException::withMessages(['_form' => 'Não há mudança de vencimento para desfazer.']);
            }
            if (! self::undoable($last)) {
                throw ValidationException::withMessages([
                    '_form' => 'Houve baixa, estorno ou devolução nesta parcela depois da mudança. Reparcele de novo.',
                ]);
            }
            foreach ($this->locks as $source) {
                foreach ($source->reasons([$installmentId]) as $reason) {
                    throw ValidationException::withMessages(['_form' => $reason]);
                }
            }
            $previous = substr((string) $last->previous_due_on, 0, 10);
            if ($previous < $entry->issued_on->toDateString()) {
                throw ValidationException::withMessages([
                    '_form' => 'A emissão mudou, e o vencimento anterior ficaria antes dela. Reparcele de novo.',
                ]);
            }
            $this->store->execute($entry, $installment, 'undo', $previous, $data->reason, (int) $last->id);
        });
    }

    /** Última mudança ainda valendo. */
    public static function last(int $installmentId): ?\stdClass
    {
        $row = DB::table('financial_installment_reschedules as change')->where('change.installment_id', $installmentId)
            ->where('change.kind', '<>', 'undo')
            ->whereNotExists(fn ($query) => $query->from('financial_installment_reschedules as undo')
                ->whereColumn('undo.undoes_id', 'change.id'))
            ->orderByDesc('change.sequence')->first(['change.*']);

        return $row instanceof \stdClass ? $row : null;
    }

    public static function undoable(\stdClass $change): bool
    {
        $recorded = $change->last_settlement_id === null ? null : (int) $change->last_settlement_id;

        return $recorded === StoreRescheduleAction::lastSettlement((int) $change->installment_id);
    }
}
