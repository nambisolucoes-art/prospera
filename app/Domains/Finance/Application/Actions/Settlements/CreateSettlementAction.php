<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Checks\EnsureCheckAccountsAction;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Settlements\CreateSettlementData;
use App\Domains\Finance\Application\Queries\Cards\SettlementAccountsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;

/** Baixa posterior ao cadastro. Com `replaces_id`, corrige: estorna a anterior e registra esta na mesma gravação. */
final readonly class CreateSettlementAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private PostSettlementAction $post,
        private LockFinancialResourcesAction $lock,
        private UndoSettlementAction $undo,
        private EnsureFinancialBalancesAction $ensureBalances,
        private SettlementAccountsQuery $accounts,
        private EnsureCheckAccountsAction $checkAccounts,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(
        CreateSettlementData $data,
        AccessNode $node,
        EntryDirection $direction,
        int $entryId,
        array $payload,
    ): array {
        $this->authorize->execute($direction, 'settle', $node);
        if ($data->replacesId !== null) {
            $this->authorize->execute($direction, 'reverse', $node);
        }
        $payload['entry'] = $entryId;

        return $this->submit->execute($node->accountId, $data->submissionKey, 'settle', $payload,
            function (int $submissionId) use ($data, $node, $direction, $entryId): array {
                $context = $this->findContext->require($node->accountId);
                $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
                $entry->ensureActive();
                $posted = [];
                if ($data->settlement->hasChecks()) {
                    $this->checkAccounts->execute($context);
                }
                $this->lock->execute(
                    $context,
                    $data->replacesId === null ? [] : [$data->replacesId],
                    $this->accounts->execute($context, $data->settlement),
                    checkIds: $data->settlement->checkIds(),
                );
                if ($data->replacesId !== null) {
                    $reversal = $this->undo->execute(
                        $context,
                        $entry,
                        $data->replacesId,
                        (string) $data->replaceReason,
                        $data->acknowledged,
                        checkBalances: false,
                        submissionId: $submissionId,
                        correcting: true,
                    );
                    $posted[] = $reversal->id;
                }
                // Formas com datas diferentes viram uma baixa por data, e cada cheque tem a sua. A primeira é a que substitui a corrigida.
                $operations = [];
                foreach ($data->settlement->byDate() as $settlement) {
                    $operations[] = $this->post->execute(
                        $context,
                        $entry,
                        $settlement,
                        $submissionId,
                        $data->acknowledged,
                        replacesId: $operations === [] ? $data->replacesId : null,
                        checkBalances: false,
                    )->id;
                }
                $this->ensureBalances->execute([...$posted, ...$operations], 'settlement.payments', 'settlement.effective_on');

                return ['operation_id' => $operations[0], 'entry_id' => $entry->id];
            });
    }
}
