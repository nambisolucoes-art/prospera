<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\Entries\EntryDocumentQuery;
use App\Domains\Finance\Application\Queries\Entries\RefundableAmountQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Reports\ReceiptPdf;
use App\Domains\Finance\Application\Reports\StatementPdf;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use App\Domains\Organization\Domain\ValueObjects\ReceiptText;

/** Recibo, comprovante ou demonstrativo das parcelas marcadas, em um só PDF. Só lê: nada do lançamento muda. */
final readonly class PrintEntryDocumentAction
{
    public function __construct(
        private AuthorizeEntryAction $authorize,
        private FindFinanceContextQuery $findContext,
        private EntryDocumentQuery $documents,
        private RefundableAmountQuery $refundable,
        private ReportIdentityQuery $identity,
        private ReceiptPdf $receipt,
        private StatementPdf $statement,
    ) {}

    /** @param list<int> $ids */
    public function execute(AccessNode $node, EntryDirection $direction, string $document, array $ids): string
    {
        $this->authorize->execute($direction, 'view', $node);
        $context = $this->findContext->require($node->accountId);
        $titles = $this->documents->titles($context, $direction, $ids);
        $identity = $this->identity->execute($node->accountId);
        if ($document === 'recibo') {
            $titles = array_map(fn (array $title): array => [...$title, 'receipt' => $this->documents->receipt($title)], $titles);
            $text = DocumentSettings::query()->where('account_id', $node->accountId)->value('receipt_text') ?? ReceiptText::DEFAULT;
            $pdf = $this->receipt->render($direction, $identity, (string) $text, $titles, $context->today);
        } else {
            $titles = array_map(fn (array $title): array => [...$title, 'refunded' => $this->documents->refunded($title['entry']),
                'refund_due' => $this->refundable->unpaid($title['entry']['id'])], $titles);
            $pdf = $this->statement->render($direction, $identity, $titles, $document === 'demonstrativo-duas-vias');
        }
        $name = $document !== 'recibo' ? 'Demonstrativo' : ($direction === EntryDirection::Receivable ? 'Recibo' : 'Comprovante de pagamento');
        foreach ($titles as $title) {
            AuditLog::record('financial-entry', $title['entry']['id'], $node->accountId, 'exported', $name.', lançamento '.$title['entry']['number'],
                companyId: $context->companyId);
        }

        return $pdf;
    }
}
