<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Checks\EnsureCheckAccountsAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Settlements\PostSettlementAction;
use App\Domains\Finance\Application\Data\Entries\CreateEntryData;
use App\Domains\Finance\Application\Queries\Cards\SettlementAccountsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;

/** Cadastro do lançamento, com ou sem a baixa. Falha em qualquer parte desfaz tudo (plano 005, seção 6.3). */
final readonly class CreateEntryAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private RegisterEntryAction $register,
        private PostSettlementAction $settle,
        private SettlementAccountsQuery $accounts,
        private LockFinancialResourcesAction $lock,
        private EnsureCheckAccountsAction $checkAccounts,
    ) {}

    /**
     * @param  array<string,mixed>  $payload  Conteúdo enviado, para reconhecer a repetição
     * @return array<string,mixed>
     */
    public function execute(CreateEntryData $data, AccessNode $node, EntryDirection $direction, array $payload): array
    {
        $this->authorize->execute($direction, 'create', $node);
        if ($data->settlement !== null) {
            $this->authorize->execute($direction, 'settle', $node);
        }

        return $this->submit->execute($node->accountId, $data->submissionKey, 'create-'.$direction->value, $payload,
            function (int $submissionId) use ($data, $node, $direction): array {
                $context = $this->findContext->require($node->accountId);
                if ($data->settlement !== null) {
                    if ($data->settlement->hasChecks()) {
                        $this->checkAccounts->execute($context);
                    }
                    // As contas financeiras vêm antes do contador na ordem de travas.
                    $this->lock->execute($context, [], $this->accounts->execute($context, $data->settlement), checkIds: $data->settlement->checkIds());
                }
                $result = $this->register->execute($context, $direction, $data->entry, $submissionId);
                foreach ($data->settlement?->byDate() ?? [] as $settlement) {
                    $this->settle->execute(
                        $context,
                        $result['entry'],
                        $settlement,
                        $submissionId,
                        $data->acknowledged,
                        references: $result['installments'],
                    );
                }

                return ['entry_id' => $result['entry']->id, 'number' => $result['entry']->number];
            });
    }
}
