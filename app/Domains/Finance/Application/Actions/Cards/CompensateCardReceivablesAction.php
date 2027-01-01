<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Data\Cards\CompensateCardReceivablesData;
use App\Domains\Finance\Application\Data\Cards\CreateCardClearingsData;
use App\Domains\Finance\Application\Queries\Cards\CardReceivableSourceQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use Illuminate\Support\Facades\Gate;

/**
 * Compensação convencional: um depósito para cada maquineta, na conta do cadastro dela e com a taxa prevista. Valor do banco
 * diferente, devolução descontada e depósito dividido são da conciliação (plano 005, seção 8.4).
 */
final readonly class CompensateCardReceivablesAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private CardReceivableSourceQuery $source,
        private ClearCardReceivablesAction $clear,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(CompensateCardReceivablesData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-receivables.clear', $node);
        $context = $this->findContext->require($node->accountId);
        $rows = $this->source->execute($context->companyId)->whereIn('receivable.id', array_keys($data->receivables))
            ->orderBy('terminal.name')->orderBy('sale.terminal_id')->orderBy('receivable.due_on')->orderBy('receivable.id')
            ->get(CardReceivableSourceQuery::columns());
        abort_if($rows->count() !== count($data->receivables), 404);

        $groups = [];
        foreach ($rows as $row) {
            $groups[$row->terminal_id.'-'.CardReceivableSourceQuery::operatorKey($row)][] = $data->receivables[(int) $row->id];
        }

        return $this->clear->execute(
            CreateCardClearingsData::whole(array_values($groups), $data->effectiveOn, $data->submissionKey, $data->acknowledged),
            $node,
            $payload,
        );
    }
}
