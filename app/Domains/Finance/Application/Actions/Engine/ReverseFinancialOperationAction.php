<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Espelho exato de uma operação, na data original. É o único jeito de desfazer uma operação,
 * seja qual for o motivo: o texto do motivo vai para a auditoria e não muda o resultado.
 *
 * Interna ao motor: quem chama autoriza, trava o que depende da operação e desfaz os próprios vínculos.
 */
final readonly class ReverseFinancialOperationAction
{
    public function __construct(private PostFinancialOperationAction $post) {}

    public function execute(
        FinanceContext $context,
        FinancialOperation $operation,
        string $reason,
        bool $acknowledged = false,
        bool $checkBalances = true,
        ?int $submissionId = null,
    ): FinancialOperation {
        $locked = FinancialOperation::query()->where('company_id', $context->companyId)->lockForUpdate()
            ->findOrFail($operation->id);
        if ($locked->kind === OperationKind::Reversal) {
            throw ValidationException::withMessages(['_form' => 'Um estorno não pode ser estornado. Registre de novo.']);
        }
        if ($locked->isReversed()) {
            throw ValidationException::withMessages(['_form' => 'Esta operação já foi estornada.']);
        }

        $movements = DB::table('financial_movements')->where('operation_id', $locked->id)->orderBy('position')->get()
            ->map(fn ($row): MovementDraft => new MovementDraft(
                (int) $row->financial_account_id,
                Money::of($row->amount)->negated(),
                $row->description,
                $row->role,
                (int) $row->id,
            ))->all();

        return $this->post->execute($context, new OperationDraft(
            kind: OperationKind::Reversal,
            effectiveOn: $locked->effective_on,
            movements: array_values($movements),
            documentNumber: $locked->document_number,
            description: $locked->description,
            reason: $reason,
            reversalOfId: $locked->id,
            submissionId: $submissionId,
            acknowledged: $acknowledged,
            dateField: '_form',
        ), $checkBalances);
    }
}
