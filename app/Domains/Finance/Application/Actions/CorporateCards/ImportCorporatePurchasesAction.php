<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\CorporateCards\ImportCorporatePurchasesData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\CorporatePurchase;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Carrega compras no cartão anteriores ao sistema: cria as parcelas e a dívida, sem despesa (plano 005, seção 9.10). */
final readonly class ImportCorporatePurchasesAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private PostFinancialOperationAction $post,
        private StoreCorporatePurchaseAction $store,
        private CardPositionQuery $position,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(ImportCorporatePurchasesData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-bills.import', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'corporate-opening', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $card = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('id', $data->cardId)->first();
                if ($card === null) {
                    throw ValidationException::withMessages(['card_id' => 'Selecione um cartão da empresa.']);
                }
                $this->validate($data);
                $this->lock->execute($context, [], [(int) $card->financial_account_id]);
                $total = Money::sum(array_column($data->rows, 'amount'));
                $count = count($data->rows);
                $label = 'Compras anteriores no '.CorporateCard::title($card->name, $card->last_digits)
                    .', '.$count.($count === 1 ? ' parcela' : ' parcelas');
                $operation = $this->post->execute($context, new OperationDraft(
                    kind: OperationKind::CardOpening,
                    effectiveOn: $data->effectiveOn,
                    movements: [new MovementDraft((int) $card->financial_account_id, $total->negated(), $label)],
                    description: $label,
                    submissionId: $submissionId,
                ), checkBalances: false);
                $first = null;
                foreach ($data->rows as $row) {
                    $id = $this->store->execute($context, new CorporatePurchase($card, [[
                        'closing_on' => CarbonImmutable::parse($row['closing_on']), 'due_on' => CarbonImmutable::parse($row['due_on']),
                        'amount' => $row['amount'],
                    ]]), [
                        'operation_id' => $operation->id, 'purchased_on' => $row['purchased_on'], 'receipt' => $row['receipt'],
                        'description' => $row['description'],
                    ]);
                    $first ??= $id;
                }
                $this->position->ensure([(int) $card->financial_account_id]);
                AuditLog::record('corporate-purchase', (int) $first, $context->accountId, 'imported', $label, [
                    'total' => ['label' => 'Total carregado', 'before' => null, 'after' => $total->formatted()],
                ], $context->companyId);

                return ['operation_id' => $operation->id];
            });
    }

    private function validate(ImportCorporatePurchasesData $data): void
    {
        $errors = [];
        foreach ($data->rows as $index => $row) {
            if ($row['purchased_on'] > $data->effectiveOn->toDateString()) {
                $errors["rows.{$index}.purchased_on"] = 'A compra não pode ser depois da data de início.';
            }
            if ($row['closing_on'] < $row['purchased_on']) {
                $errors["rows.{$index}.closing_on"] = 'O fechamento não pode ser anterior à compra.';
            }
            if ($row['due_on'] < $row['closing_on']) {
                $errors["rows.{$index}.due_on"] = 'O vencimento não pode ser anterior ao fechamento.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
