<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Settlements\SettleBatchData;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quitação rápida: o saldo inteiro de cada parcela escolhida, com uma baixa própria para cada uma, na mesma data, forma
 * e conta. Ou todas são registradas, ou nenhuma.
 */
final readonly class SettleBatchAction
{
    /** Campo da baixa comum => campo da tela */
    private const SHARED = [
        'settlement.payments.0.payment_method_id' => 'payment_method_id',
        'settlement.payments.0.financial_account_id' => 'financial_account_id',
        'settlement.effective_on' => 'effective_on', 'acknowledged' => 'acknowledged',
    ];

    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private PostSettlementAction $post,
        private LockFinancialResourcesAction $lock,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(SettleBatchData $data, AccessNode $node, EntryDirection $direction, array $payload): array
    {
        $this->authorize->execute($direction, 'settle', $node);
        $payload['direction'] = $direction->value;

        return $this->submit->execute($node->accountId, $data->submissionKey, 'settle-batch', $payload,
            function (int $submissionId) use ($data, $node, $direction): array {
                $context = $this->findContext->require($node->accountId);
                $this->ensureCommonMethod($context, $direction, $data->paymentMethodId);
                $ids = array_keys($data->balances);
                $owners = DB::table('financial_installments')->where('company_id', $context->companyId)
                    ->where('direction', $direction->value)->whereIn('id', $ids)->pluck('entry_id', 'id');
                abort_if($owners->count() !== count($ids), 404);
                $entries = FinancialEntry::query()->where('company_id', $context->companyId)->whereIn('id', $owners->unique()->values())
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $installments = DB::table('financial_installments')->whereIn('id', $ids)->get()->keyBy('id');

                $errors = [];
                foreach ($ids as $index => $id) {
                    $problem = self::problem($entries->get($owners[$id]), $installments->get($id), $data->balances[$id]);
                    if ($problem !== null) {
                        $errors["installments.{$index}"] = $problem;
                    }
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                $this->lock->execute($context, [], [$data->financialAccountId]);
                $operations = [];
                foreach ($ids as $index => $id) {
                    try {
                        $operations[] = $this->post->execute(
                            $context,
                            $entries->get($owners[$id]) ?? abort(404),
                            $this->settlement($data, $id),
                            $submissionId,
                            $data->acknowledged,
                            checkBalances: false,
                        )->id;
                    } catch (ValidationException $exception) {
                        $shared = [];
                        foreach ($exception->errors() as $field => $messages) {
                            if (isset(self::SHARED[$field])) {
                                $shared[self::SHARED[$field]] = $messages[0];
                            } else {
                                $errors["installments.{$index}"] ??= $messages[0];
                            }
                        }
                        // Data, forma e conta valem para todas: uma recusa basta.
                        if ($shared !== []) {
                            throw ValidationException::withMessages($shared);
                        }
                    }
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
                $this->ensureBalances->execute($operations, 'financial_account_id', 'effective_on');

                return ['count' => count($operations), 'operation_ids' => $operations, 'total' => Money::sum($data->balances)->decimal()];
            });
    }

    private function settlement(SettleBatchData $data, int $installmentId): SettlementInput
    {
        $amount = $data->balances[$installmentId]->decimal();

        return SettlementInput::from([
            'effective_on' => $data->effectiveOn, 'notes' => $data->notes,
            'installments' => [['id' => $installmentId, 'principal' => $amount]],
            'payments' => [[
                'payment_method_id' => $data->paymentMethodId, 'financial_account_id' => $data->financialAccountId, 'amount' => $amount,
            ]],
        ]);
    }

    /** Cartão pede maquineta, modalidade e parcelas de cada título. */
    private function ensureCommonMethod(FinanceContext $context, EntryDirection $direction, int $methodId): void
    {
        $behavior = DB::table('payment_methods')->where('account_id', $context->accountId)->where('id', $methodId)
            ->where('active', true)->value($direction->behaviorColumn());
        if ($behavior !== null && $behavior !== SettlementBehavior::Direct->value) {
            throw ValidationException::withMessages([
                'payment_method_id' => 'Esta forma pede dados de cada título. Use a quitação manual.',
            ]);
        }
    }

    private static function problem(?FinancialEntry $entry, ?\stdClass $installment, Money $expected): ?string
    {
        abort_if($entry === null || $installment === null, 404);
        $renegotiated = Money::of($installment->renegotiated_amount);
        $balance = Money::of($installment->amount)->minus(Money::of($installment->settled_amount))->minus($renegotiated);

        return match (true) {
            $entry->canceled_at !== null => 'Este lançamento está cancelado.',
            $renegotiated->isPositive() => 'Esta parcela foi renegociada.',
            ! $balance->isPositive() => 'Esta parcela já está quitada.',
            $balance->cents !== $expected->cents => 'O saldo mudou para '.$balance->formatted().'. Atualize a lista.',
            default => null,
        };
    }
}
