<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Statements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Queries\Statements\FinancialStatementQuery;
use App\Domains\Finance\Application\Reports\FinancialStatementPdf;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ExportFinancialStatementAction
{
    /** Cerca de 95 páginas. Acima disso a emissão é recusada, sem cortar linhas. */
    public const LIMIT = 5000;

    public function __construct(
        private FindFinanceContextQuery $findContext,
        private FinancialStatementQuery $statement,
        private FinancialStatementPdf $report,
        private ReportIdentityQuery $identity,
    ) {}

    /** @param array<string,mixed> $input */
    public function execute(AccessNode $node, array $input, string $userName): string
    {
        Gate::authorize('account.financial-statements.export', $node);
        Gate::authorize('account.financial-balances.view', $node);
        $context = $this->findContext->require($node->accountId);
        $filters = StatementFilterData::fromInput($input, $context->today);
        $account = FinancialAccount::query()->where('company_id', $context->companyId)
            ->findOrFail($filters->financialAccountId);
        $summary = $this->statement->summary($account->id, $filters);
        if ($summary['visible'] > self::LIMIT) {
            throw ValidationException::withMessages([
                'from' => 'O período tem mais de 5.000 linhas. Escolha um período menor.',
            ]);
        }

        $statement = $this->statement->all($account->id, $filters, self::LIMIT);
        $pdf = $this->report->render(
            $this->identity->execute($node->accountId),
            $account->name,
            $filters,
            $summary,
            $statement['rows'],
            $statement['days'],
            $userName,
            $account->type()->firstOrFail()->nature,
        );
        AuditLog::record('financial-account', $account->id, $node->accountId, 'exported', 'Extrato de '.$account->name);

        return $pdf;
    }
}
