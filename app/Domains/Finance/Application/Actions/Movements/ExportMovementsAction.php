<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Queries\Movements\ListMovementsQuery;
use App\Domains\Finance\Application\Queries\Movements\MovementReportQuery;
use App\Domains\Finance\Application\Reports\MovementReportCsv;
use App\Domains\Finance\Application\Reports\MovementReportPdf;
use App\Domains\Finance\Domain\Enums\MovementReportLayout;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Exporta todas as movimentações dos filtros da tela, e não só a página aberta. */
final readonly class ExportMovementsAction
{
    /** Movimentações por arquivo. Acima disso a emissão é recusada, sem cortar linhas. */
    public const LIMIT = 2500;

    /** Uma transferência estornada ocupa quatro linhas: saída e entrada, no registro e no estorno. */
    private const LINES = 4 * self::LIMIT;

    public function __construct(
        private FindFinanceContextQuery $findContext,
        private ListMovementsQuery $list,
        private MovementReportQuery $report,
        private MovementReportPdf $pdf,
        private MovementReportCsv $csv,
        private ReportIdentityQuery $identity,
    ) {}

    /**
     * @param  array<string,mixed>  $input
     * @return resource|string
     */
    public function execute(AccessNode $node, array $input, string $userName, MovementReportLayout $layout)
    {
        Gate::authorize('account.financial-transfers.list', $node);
        Gate::authorize('account.financial-transfers.export', $node);
        $balance = Gate::allows('account.financial-balances.view', $node);
        $context = $this->findContext->require($node->accountId);
        $filters = ListMovementsData::fromInput($input);
        $operations = $this->list->all($context, $filters, $balance, self::LIMIT + 1);
        $fits = count($operations) <= self::LIMIT;
        $csv = $layout === MovementReportLayout::Csv;
        $report = $fits && ! $csv ? $this->report->execute($context, $filters, $operations, self::LINES) : null;
        if (! $fits || ($report === null && ! $csv)) {
            throw ValidationException::withMessages([
                'from' => 'São mais de 2.500 movimentações. Filtre um período menor.',
            ]);
        }

        $content = $report === null ? $this->csv->render($operations) : $this->pdf->render(
            $layout,
            $this->identity->execute($node->accountId),
            $filters,
            $report['period'],
            $report['accounts'],
            $report['omitted'],
            $balance,
            $userName,
        );
        AuditLog::record(
            'company',
            $context->companyId,
            $node->accountId,
            'exported',
            'Movimentações entre contas ('.$layout->value.')',
            companyId: $context->companyId,
        );

        return $content;
    }
}
