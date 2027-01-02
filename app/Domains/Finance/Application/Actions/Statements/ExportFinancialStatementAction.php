<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Statements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Queries\Statements\FinancialStatementQuery;
use App\Domains\Finance\Application\Queries\Statements\StatementPartsQuery;
use App\Domains\Finance\Application\Reports\FinancialStatementCsv;
use App\Domains\Finance\Application\Reports\FinancialStatementPdf;
use App\Domains\Finance\Domain\Enums\FinancialStatementLayout;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ExportFinancialStatementAction
{
    /** Centenas de páginas em PDF. Acima disso a emissão é recusada, sem cortar linhas. */
    public const LIMIT = 5000;

    public function __construct(
        private FindFinanceContextQuery $findContext,
        private FinancialStatementQuery $statement,
        private StatementPartsQuery $parts,
        private FinancialStatementPdf $report,
        private FinancialStatementCsv $csv,
        private ReportIdentityQuery $identity,
    ) {}

    /**
     * @param  array<string,mixed>  $input
     * @return resource|string
     */
    public function execute(AccessNode $node, array $input, string $userName, FinancialStatementLayout $layout)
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

        $statement = $this->statement->all($context, $account->id, $filters, self::LIMIT);
        $nature = $account->type()->firstOrFail()->nature;
        $parts = $this->parts->execute(
            $account,
            $nature,
            $statement['rows'],
            Gate::allows('account.card-receivables.view', $node),
            Gate::allows('account.card-bills.view', $node),
            Gate::allows('account.checks.view', $node),
        );
        $content = $layout === FinancialStatementLayout::Csv ? $this->csv->render($statement['rows'], $statement['days'], $parts, $nature) : $this->report->render(
            $layout,
            $this->identity->execute($node->accountId),
            $account->name,
            $filters,
            $summary,
            $statement['rows'],
            $parts,
            $this->statement->composition($account->id, $filters, $nature),
            $userName,
            $nature,
        );
        AuditLog::record('financial-account', $account->id, $node->accountId, 'exported', 'Extrato de '.$account->name.' ('.$layout->value.')');

        return $content;
    }
}
