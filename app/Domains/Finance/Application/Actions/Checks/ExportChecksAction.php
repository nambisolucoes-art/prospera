<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Checks\ListChecksData;
use App\Domains\Finance\Application\Queries\Checks\CheckPresenter;
use App\Domains\Finance\Application\Queries\Checks\CheckSourceQuery;
use App\Domains\Finance\Application\Queries\Checks\ListChecksQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Reports\ChecksCsv;
use App\Domains\Finance\Application\Reports\ChecksPdf;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Exporta os cheques com os filtros da tela. */
final readonly class ExportChecksAction
{
    /** Acima disso a exportação é recusada, sem cortar linhas. */
    public const LIMIT = 10_000;

    public function __construct(
        private FindFinanceContextQuery $findContext,
        private ListChecksQuery $list,
        private CheckPresenter $presenter,
        private ChecksPdf $pdf,
        private ChecksCsv $csv,
        private ReportIdentityQuery $identity,
    ) {}

    /** @param array<string,mixed> $input */
    public function execute(AccessNode $node, array $input, string $userName, bool $csv): string
    {
        Gate::authorize('account.checks.view', $node);
        Gate::authorize('account.checks.export', $node);
        $context = $this->findContext->require($node->accountId);
        $filters = ListChecksData::fromInput($input);
        $found = $this->list->ordered($context, $filters)->limit(self::LIMIT + 1)->get(CheckSourceQuery::columns());
        if ($found->count() > self::LIMIT) {
            throw ValidationException::withMessages([
                'from' => 'São mais de '.number_format(self::LIMIT, 0, ',', '.').' cheques. Filtre um período menor.',
            ]);
        }
        $rows = array_values($found->map(fn (\stdClass $row): array => $this->presenter->row($row, []))->all());
        $names = [
            'bank' => $filters->bankId === null ? null : DB::table('banks')
                ->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', $context->accountId))
                ->where('id', $filters->bankId)->value('name'),
            'account' => $filters->accountId === null ? null : DB::table('financial_accounts')
                ->where('company_id', $context->companyId)->where('id', $filters->accountId)->value('name'),
        ];
        $content = $csv ? $this->csv->render($rows)
            : $this->pdf->render($this->identity->execute($node->accountId), $rows, $filters, $names, $userName);
        AuditLog::record('company', $context->companyId, $node->accountId, 'exported', 'Controle de cheques ('.($csv ? 'csv' : 'pdf').')',
            companyId: $context->companyId);

        return $content;
    }
}
