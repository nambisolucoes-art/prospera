<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Application\Queries\CorporateCards\CardBillRemaindersQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCardChargesQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Reports\CardChargesCsv;
use App\Domains\Finance\Application\Reports\CardChargesPdf;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Exporta as parcelas do cartão escolhido com os filtros da tela. */
final readonly class ExportCardChargesAction
{
    /** Acima disso a exportação é recusada, sem cortar linhas. */
    public const LIMIT = 10_000;

    public function __construct(
        private FindFinanceContextQuery $findContext,
        private ListCardChargesQuery $list,
        private CardBillRemaindersQuery $remainders,
        private CardChargesPdf $pdf,
        private CardChargesCsv $csv,
        private ReportIdentityQuery $identity,
    ) {}

    /** @param array<string,mixed> $input */
    public function execute(AccessNode $node, array $input, string $userName, bool $csv): string
    {
        Gate::authorize('account.card-bills.list', $node);
        Gate::authorize('account.card-bills.export', $node);
        $context = $this->findContext->require($node->accountId);
        $filters = ListCardChargesData::fromInput($input);
        if ($filters->cardId === null) {
            throw ValidationException::withMessages(['card' => 'Selecione o cartão para exportar.']);
        }
        $card = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('id', $filters->cardId)->first(['name', 'last_digits']);
        abort_if($card === null, 404);
        $found = $this->list->ordered($context, $filters)->limit(self::LIMIT + 1)->get();
        if ($found->count() > self::LIMIT) {
            throw ValidationException::withMessages(['card' => 'São mais de '.number_format(self::LIMIT, 0, ',', '.').' registros. Filtre um período menor.']);
        }
        $today = $context->today->toDateString();
        $rows = array_values($found->map(static fn (\stdClass $row): array => ListCardChargesQuery::present($row, $today))->all());
        // As mesmas linhas da listagem, na mesma ordem.
        $rows = [...$this->remainders->rows($context, $filters), ...$rows];
        $name = CorporateCard::title($card->name, $card->last_digits);
        $content = $csv ? $this->csv->render($rows)
            : $this->pdf->render($this->identity->execute($node->accountId), $name, $rows, $filters, $userName);
        AuditLog::record('company', $context->companyId, $node->accountId, 'exported', 'Cartões a pagar ('.($csv ? 'csv' : 'pdf').')',
            companyId: $context->companyId);

        return $content;
    }
}
