<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\ImportCardReceivablesData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Carrega repasses de vendas anteriores ao sistema: cria a agenda e o saldo da maquineta, sem receita (plano 005, 8.4). */
final readonly class ImportCardReceivablesAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private PostFinancialOperationAction $post,
        private CardPositionQuery $position,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(ImportCardReceivablesData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-receivables.import', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'card-opening', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $terminal = DB::table('card_terminals')->where('company_id', $context->companyId)->where('id', $data->terminalId)
                    ->sharedLock()->first();
                if ($terminal === null) {
                    throw ValidationException::withMessages(['terminal_id' => 'Selecione uma maquineta da empresa.']);
                }
                $this->validate($data);
                $total = Money::sum(array_column($data->rows, 'gross'));
                $count = count($data->rows);
                $label = 'Repasses anteriores de '.$terminal->name.', '.$count.($count === 1 ? ' repasse' : ' repasses');
                $operation = $this->post->execute($context, new OperationDraft(
                    kind: OperationKind::CardOpening,
                    effectiveOn: $data->effectiveOn,
                    movements: [new MovementDraft((int) $terminal->financial_account_id, $total, $label)],
                    description: $label,
                    submissionId: $submissionId,
                ), checkBalances: false);

                $scope = ['account_id' => $context->accountId, 'company_id' => $context->companyId];
                foreach ($data->rows as $row) {
                    $sale = DB::table('card_transactions')->insertGetId([
                        ...$scope, 'operation_id' => $operation->id, 'terminal_id' => $terminal->id,
                        'terminal_name' => $terminal->name, 'financial_account_id' => $terminal->financial_account_id,
                        'sold_on' => $row['sold_on'], 'modality' => $data->modality->value, 'receipt' => $row['receipt'],
                        'description' => $row['description'], 'installments' => 1, 'gross' => $row['gross']->decimal(),
                        'basis_points' => 0, 'fixed_fee' => '0.00', 'terms' => '{}', 'supplier_id' => $terminal->supplier_id,
                        'fee_item_id' => $terminal->fee_item_id, 'fee_method_id' => $terminal->fee_method_id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('card_receivables')->insert([
                        ...$scope, 'transaction_id' => $sale, 'sequence' => 1, 'due_on' => $row['due_on'],
                        'gross' => $row['gross']->decimal(), 'fee' => $row['fee']->decimal(),
                    ]);
                }
                $this->position->ensure([(int) $terminal->financial_account_id]);
                AuditLog::record('card-clearing', $operation->id, $context->accountId, 'imported', $label, [
                    'total' => ['label' => 'Total carregado', 'before' => null, 'after' => $total->formatted()],
                ], $context->companyId);

                return ['operation_id' => $operation->id];
            });
    }

    private function validate(ImportCardReceivablesData $data): void
    {
        $errors = [];
        foreach ($data->rows as $index => $row) {
            if (! $row['gross']->isPositive()) {
                $errors["rows.{$index}.gross"] = 'Informe um valor maior que zero.';
            } elseif ($row['fee']->cents > $row['gross']->cents) {
                $errors["rows.{$index}.fee"] = 'A taxa não pode passar do valor.';
            }
            if ($row['sold_on'] > $data->effectiveOn->toDateString()) {
                $errors["rows.{$index}.sold_on"] = 'A venda não pode ser depois da data de início.';
            }
            if ($row['due_on'] < $row['sold_on']) {
                $errors["rows.{$index}.due_on"] = 'O repasse não pode ser anterior à venda.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
