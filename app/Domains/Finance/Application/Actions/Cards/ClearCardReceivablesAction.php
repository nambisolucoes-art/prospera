<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\CreateCardClearingsData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Registra os depósitos montados pelo operador, todos ou nenhum. Com `replaces_id`, corrige: estorna o anterior e registra
 * este na mesma gravação.
 */
final readonly class ClearCardReceivablesAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private PostCardClearingAction $post,
        private CardPositionQuery $position,
        private UndoCardClearingAction $undo,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(CreateCardClearingsData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-receivables.clear', $node);
        if ($data->replacesId !== null) {
            Gate::authorize('account.card-receivables.reverse', $node);
        }

        return $this->submit->execute($node->accountId, $data->submissionKey, 'card-clearing', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $operation = $data->replacesId === null ? null : $this->undo->find($context, $data->replacesId);
                // Na correção, o repasse retirado do depósito também volta a ter saldo.
                $original = $operation === null ? [] : DB::table('card_clearing_items as item')
                    ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
                    ->where('clearing.operation_id', $operation->id)->pluck('item.receivable_id')->map(intval(...))->all();
                $requested = array_merge(...array_map(
                    static fn (array $deposit): array => array_column($deposit['items'], 'receivable_id'),
                    $data->deposits,
                ));
                if ($operation !== null && array_diff($requested, $original) !== []) {
                    throw ValidationException::withMessages([
                        '_form' => 'A correção só aceita recebíveis que já estavam neste depósito.',
                    ]);
                }
                // A venda estornada que entra como desconto é travada junto.
                $receivables = [...$original, ...$requested,
                    ...array_merge(...array_map(static fn (array $deposit): array => array_keys($deposit['adjustments']), $data->deposits))];
                $sales = DB::table('card_receivables')->where('company_id', $context->companyId)->whereIn('id', $receivables)
                    ->distinct()->pluck('transaction_id')->map(intval(...))->all();
                DB::table('card_terminals')->where('company_id', $context->companyId)
                    ->whereIn('id', DB::table('card_transactions')->whereIn('id', $sales)->select('terminal_id'))
                    ->orderBy('id')->sharedLock()->pluck('id');

                // Com a maquineta travada, a conta de depósito não muda até o fim. A correção fica na conta original.
                $originalAccount = $operation === null ? null : (int) DB::table('card_clearings')->where('operation_id', $operation->id)
                    ->value('financial_account_id');
                $accounts = $originalAccount !== null ? [$originalAccount] : DB::table('card_terminals')
                    ->whereIn('id', DB::table('card_transactions')->whereIn('id', $sales)->select('terminal_id'))
                    ->pluck('settlement_account_id')->map(intval(...))->all();

                $entries = $operation === null ? [] : $this->undo->entryIds($operation->id);
                FinancialEntry::query()->where('company_id', $context->companyId)->whereIn('id', $entries)->orderBy('id')
                    ->lockForUpdate()->pluck('id');
                $this->lock->execute(
                    $context,
                    $operation === null ? [] : [$operation->id],
                    array_values(array_unique([
                        ...$accounts,
                        ...DB::table('card_transactions')->whereIn('id', $sales)->distinct()->pluck('financial_account_id')
                            ->map(intval(...))->all(),
                    ])),
                    saleIds: array_values($sales),
                );

                $posted = [];
                if ($operation !== null) {
                    $posted[] = $this->undo->execute(
                        $context,
                        $operation,
                        (string) $data->replaceReason,
                        $data->acknowledged,
                        $submissionId,
                    )->id;
                }
                $numbers = [];
                foreach ($data->deposits as $index => $deposit) {
                    $new = $this->post->execute(
                        $context,
                        $deposit,
                        "deposits.{$index}",
                        $submissionId,
                        $data->acknowledged,
                        $operation?->id,
                        $originalAccount,
                    );
                    $posted[] = $new->id;
                    $numbers[] = $new->number;
                }
                if ($operation !== null) {
                    $this->undo->ensureAdjustmentsCovered(array_values($original));
                }
                // Uma conferência por lote: a cada depósito, ela somaria de novo toda a agenda da maquineta.
                $this->position->ensure(array_values(DB::table('card_transactions')->whereIn('id', $sales)->distinct()
                    ->pluck('financial_account_id')->map(intval(...))->all()));
                $this->ensureBalances->execute($posted);

                return ['operations' => $numbers];
            });
    }
}
