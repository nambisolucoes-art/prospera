<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Application\Queries\CorporateCards\ListPayableBillsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryFilterLabelsQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryReportQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Reports\EntryReportCsv;
use App\Domains\Finance\Application\Reports\EntryReportPdf;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\EntryReportLayout;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Exporta todas as parcelas dos filtros da tela, e não só a página aberta. */
final readonly class ExportEntriesAction
{
    public function __construct(
        private AuthorizeEntryAction $authorize,
        private FindFinanceContextQuery $findContext,
        private EntryReportQuery $report,
        private EntryFilterLabelsQuery $labels,
        private ListPayableBillsQuery $bills,
        private EntryReportPdf $pdf,
        private EntryReportCsv $csv,
        private ReportIdentityQuery $identity,
    ) {}

    /**
     * @param  array<string,mixed>  $input
     * @return resource|string
     */
    public function execute(AccessNode $node, EntryDirection $direction, EntryReportLayout $layout, array $input, string $userName)
    {
        $this->authorize->execute($direction, 'list', $node);
        $this->authorize->execute($direction, 'export', $node);
        $context = $this->findContext->require($node->accountId);
        $filters = ListEntriesData::fromInput($input);
        if ($this->report->count($context, $direction, $filters) > $layout->limit()) {
            throw ValidationException::withMessages([
                'from' => 'São mais de '.number_format($layout->limit(), 0, ',', '.').' parcelas. Filtre um período menor.',
            ]);
        }

        $rows = $this->report->rows($context, $direction, $filters);
        $bills = $direction === EntryDirection::Payable && $filters->bills && Gate::allows('account.card-bills.list', $node)
            ? $this->bills->execute($context, $filters, false, null)['rows'] : [];
        $content = $layout === EntryReportLayout::Csv
            ? $this->csv->render($direction, $rows, $bills)
            : $this->pdf->render(
                $direction,
                $layout,
                $this->identity->execute($node->accountId),
                $this->labels->summary($context, $direction, $filters),
                $rows,
                $bills,
                $userName,
            );
        AuditLog::record(
            'company',
            $context->companyId,
            $node->accountId,
            'exported',
            'Relatório de contas a '.($direction === EntryDirection::Receivable ? 'receber' : 'pagar').' ('.$layout->value.')',
            companyId: $context->companyId,
        );

        return $content;
    }
}
