<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Entries\RescheduleInstallmentData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Muda o vencimento do saldo na mesma parcela. Valor, competência, emissão e baixas ficam como estão. */
final readonly class RescheduleInstallmentAction
{
    /** @param iterable<InstallmentLockSource> $locks */
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private StoreRescheduleAction $store,
        #[Tag('finance.installment-lock')] private iterable $locks,
    ) {}

    public function execute(
        RescheduleInstallmentData $data,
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
            if (Money::of($installment->settled_amount)->cents >= Money::of($installment->amount)->cents) {
                throw ValidationException::withMessages(['_form' => 'Esta parcela está quitada.']);
            }
            foreach ($this->locks as $source) {
                foreach ($source->reasons([$installmentId]) as $reason) {
                    throw ValidationException::withMessages(['_form' => $reason]);
                }
            }

            $due = $data->dueOn->toDateString();
            if ($due === substr((string) $installment->due_on, 0, 10)) {
                throw ValidationException::withMessages(['due_on' => 'Escolha uma data diferente do vencimento atual.']);
            }
            if ($data->correction) {
                if (DB::table('financial_settlement_installments')->where('installment_id', $installmentId)->exists()) {
                    throw ValidationException::withMessages([
                        'correction' => 'Esta parcela já teve baixa. Use o reparcelamento, sem marcar correção.',
                    ]);
                }
                if ($due < $entry->issued_on->toDateString()) {
                    throw ValidationException::withMessages(['due_on' => 'O vencimento não pode ser anterior à emissão.']);
                }
            } elseif ($due < $context->today->toDateString()) {
                $settled = DB::table('financial_settlement_installments')->where('installment_id', $installmentId)->exists();
                throw ValidationException::withMessages(['due_on' => 'O novo vencimento precisa ser hoje ou depois.'
                    .($settled ? '' : ' Se a data foi digitada errada, marque a opção abaixo.')]);
            }

            $this->store->execute($entry, $installment, $data->correction ? 'correction' : 'reschedule', $due, $data->reason);
        });
    }
}
