<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use Illuminate\Support\Facades\Gate;

/** Permissões dos dois lados do lançamento. Cada slug fica literal para a sincronização descobri-lo. */
final readonly class AuthorizeEntryAction
{
    public function execute(EntryDirection $direction, string $ability, AccessNode $node): void
    {
        match ([$direction, $ability]) {
            [EntryDirection::Receivable, 'list'] => Gate::authorize('account.receivables.list', $node),
            [EntryDirection::Receivable, 'export'] => Gate::authorize('account.receivables.export', $node),
            [EntryDirection::Receivable, 'view'] => Gate::authorize('account.receivables.view', $node),
            [EntryDirection::Receivable, 'create'] => Gate::authorize('account.receivables.create', $node),
            [EntryDirection::Receivable, 'update'] => Gate::authorize('account.receivables.update', $node),
            [EntryDirection::Receivable, 'cancel'] => Gate::authorize('account.receivables.cancel', $node),
            [EntryDirection::Receivable, 'classify'] => Gate::authorize('account.receivables.classify', $node),
            [EntryDirection::Receivable, 'settle'] => Gate::authorize('account.receivables.settle', $node),
            [EntryDirection::Receivable, 'adjust-charges'] => Gate::authorize('account.receivables.adjust-charges', $node),
            [EntryDirection::Receivable, 'reverse'] => Gate::authorize('account.receivables.reverse', $node),
            [EntryDirection::Receivable, 'refund'] => Gate::authorize('account.receivables.refund', $node),
            [EntryDirection::Receivable, 'reschedule'] => Gate::authorize('account.receivables.reschedule', $node),
            [EntryDirection::Payable, 'list'] => Gate::authorize('account.payables.list', $node),
            [EntryDirection::Payable, 'export'] => Gate::authorize('account.payables.export', $node),
            [EntryDirection::Payable, 'view'] => Gate::authorize('account.payables.view', $node),
            [EntryDirection::Payable, 'create'] => Gate::authorize('account.payables.create', $node),
            [EntryDirection::Payable, 'update'] => Gate::authorize('account.payables.update', $node),
            [EntryDirection::Payable, 'cancel'] => Gate::authorize('account.payables.cancel', $node),
            [EntryDirection::Payable, 'classify'] => Gate::authorize('account.payables.classify', $node),
            [EntryDirection::Payable, 'settle'] => Gate::authorize('account.payables.settle', $node),
            [EntryDirection::Payable, 'adjust-charges'] => Gate::authorize('account.payables.adjust-charges', $node),
            [EntryDirection::Payable, 'reverse'] => Gate::authorize('account.payables.reverse', $node),
            [EntryDirection::Payable, 'refund'] => Gate::authorize('account.payables.refund', $node),
            [EntryDirection::Payable, 'reschedule'] => Gate::authorize('account.payables.reschedule', $node),
            default => throw new \LogicException('Permissão desconhecida: '.$ability),
        };
    }

    /** @return array<string,bool> */
    public function abilities(EntryDirection $direction, AccessNode $node): array
    {
        return $direction === EntryDirection::Receivable ? [
            'list' => Gate::allows('account.receivables.list', $node),
            'view' => Gate::allows('account.receivables.view', $node),
            'export' => Gate::allows('account.receivables.export', $node),
            'create' => Gate::allows('account.receivables.create', $node),
            'update' => Gate::allows('account.receivables.update', $node),
            'cancel' => Gate::allows('account.receivables.cancel', $node),
            'classify' => Gate::allows('account.receivables.classify', $node),
            'settle' => Gate::allows('account.receivables.settle', $node),
            'adjust_charges' => Gate::allows('account.receivables.adjust-charges', $node),
            'reverse' => Gate::allows('account.receivables.reverse', $node),
            'refund' => Gate::allows('account.receivables.refund', $node),
            'reschedule' => Gate::allows('account.receivables.reschedule', $node),
        ] : [
            'list' => Gate::allows('account.payables.list', $node),
            'view' => Gate::allows('account.payables.view', $node),
            'export' => Gate::allows('account.payables.export', $node),
            'create' => Gate::allows('account.payables.create', $node),
            'update' => Gate::allows('account.payables.update', $node),
            'cancel' => Gate::allows('account.payables.cancel', $node),
            'classify' => Gate::allows('account.payables.classify', $node),
            'settle' => Gate::allows('account.payables.settle', $node),
            'adjust_charges' => Gate::allows('account.payables.adjust-charges', $node),
            'reverse' => Gate::allows('account.payables.reverse', $node),
            'refund' => Gate::allows('account.payables.refund', $node),
            'reschedule' => Gate::allows('account.payables.reschedule', $node),
        ];
    }
}
