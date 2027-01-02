<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Data\Entries\CancelEntryData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancela o lançamento inteiro, com motivo. Nada é apagado. */
final readonly class CancelEntryAction
{
    /** @param iterable<InstallmentLockSource> $locks */
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private UpdateEntryAction $update,
        #[Tag('finance.installment-lock')] private iterable $locks,
    ) {}

    public function execute(CancelEntryData $data, AccessNode $node, EntryDirection $direction, int $id): void
    {
        $this->authorize->execute($direction, 'cancel', $node);

        AuditLog::transaction(function () use ($data, $node, $direction, $id): void {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $entry = FinancialEntry::lockVersion($context->companyId, $direction, $id, $data->version);
            $entry->ensureActive();
            $this->assertPeriodOpen->execute($context, $entry->issued_on, '_form');
            if ($entry->origin === 'card_fee') {
                throw ValidationException::withMessages([
                    '_form' => 'Este lançamento é desfeito pelo estorno da operação que o criou.',
                ]);
            }
            if ($entry->origin === FinancialEntry::CARD_BILL) {
                throw ValidationException::withMessages([
                    '_form' => 'Este lançamento nasceu de um faturamento. Use Desfazer faturamento em Cartões a pagar.',
                ]);
            }
            $entry->ensureNotRenegotiated();
            if ($entry->origin === FinancialEntry::RENEGOTIATED) {
                throw ValidationException::withMessages([
                    '_form' => 'Este lançamento nasceu de uma renegociação. Estorne a renegociação em vez de cancelar.',
                ]);
            }
            if ($entry->hasSettledAmount()) {
                throw ValidationException::withMessages(['_form' => 'Há baixa neste lançamento. Estorne antes de cancelar.']);
            }
            $ids = DB::table('financial_installments')->where('entry_id', $entry->id)->pluck('id')->map(intval(...))->all();
            foreach ($this->locks as $source) {
                foreach ($source->reasons(array_values($ids)) as $reason) {
                    throw ValidationException::withMessages(['_form' => $reason]);
                }
            }

            $linked = FinancialEntry::query()->where('related_entry_id', $entry->id)->whereNull('canceled_at')
                ->lockForUpdate()->first();
            if ($linked !== null) {
                $this->update->releaseFreight($context, $node, $linked, $data->freightEntryAction);
            }
            $entry->cancel($data->reason, (int) Auth::id());
            $entry->saveOrFail();
            $entry->bringToTop();
        });
    }
}
