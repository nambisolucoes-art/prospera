<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Cards\ChangeSettlementAccountData;
use App\Domains\Finance\Application\Queries\Cards\CardTerminalRevision;
use App\Domains\Finance\Application\Queries\Cards\ListCardTerminalsQuery;
use App\Domains\Finance\Application\Queries\Cards\SettlementDestinationQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CardTerminal;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Muda a conta em que a operadora deposita. Vale para os recebíveis pendentes e os próximos: o que já foi compensado continua
 * na conta em que caiu, e a correção de um depósito também (plano 005, seção 8.1).
 */
final readonly class ChangeSettlementAccountAction
{
    public function __construct(private FindFinanceContextQuery $findContext, private CardTerminalRevision $revision) {}

    /** @return array{revision:string,option:array{value:string,label:string}} */
    public function execute(ChangeSettlementAccountData $data, AccessNode $node, int $id): array
    {
        Gate::authorize('account.card-terminals.update', $node);

        return AuditLog::transaction(function () use ($data, $node, $id): array {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            // A compensação trava a maquineta para leitura: a troca espera a que estiver em andamento.
            $terminal = CardTerminal::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
            if ($this->revision->execute($id) !== $data->revision) {
                throw new ConflictHttpException('Esta maquineta mudou depois que você a abriu. Carregue a versão atual para continuar.');
            }
            $name = SettlementDestinationQuery::active($context, $data->settlementAccountId)->value('account.name');
            if ($name === null || $terminal->settlement_account_id === $data->settlementAccountId) {
                throw ValidationException::withMessages([
                    'settlement_account_id' => $name === null ? 'Selecione uma conta de banco ativa.' : 'Selecione uma conta diferente da atual.',
                ]);
            }
            $before = DB::table('financial_accounts')->where('id', $terminal->settlement_account_id)->value('name');
            $terminal->settlement_account_id = $data->settlementAccountId;
            $terminal->saveOrFail();
            AuditLog::record(CardTerminal::auditType(), $terminal->id, $context->accountId, 'settlement-account-changed', $terminal->name, [
                'account' => ['label' => 'Conta de depósito', 'before' => $before, 'after' => $name],
                'pending' => ['label' => 'Recebíveis pendentes que mudam de conta', 'before' => null,
                    'after' => (string) (ListCardTerminalsQuery::pending([$terminal->id])->value('pending') ?? 0)],
                'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
            ], $context->companyId);

            return ['revision' => $this->revision->execute($id), 'option' => ['value' => (string) $data->settlementAccountId, 'label' => $name]];
        });
    }
}
