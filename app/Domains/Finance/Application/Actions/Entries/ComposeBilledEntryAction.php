<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Application\Queries\CorporateCards\BilledItemQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Edição do título de um faturamento. O item do cartão volta como foi gravado. Os acrescentados são despesa comum, com a
 * própria classificação, e dividem entre si desconto, frete e acréscimos. Interna: não grava.
 */
final readonly class ComposeBilledEntryAction
{
    public function __construct(private ComposeEntryAction $compose, private BilledItemQuery $item) {}

    public function execute(FinanceContext $context, FinancialEntry $entry, EntryInput $input): EntryComposition
    {
        $billed = $this->item->execute($entry);
        $position = array_find_key($input->items, static fn (array $row): bool => (int) ($row['id'] ?? 0) === $billed->id);
        if ($position === null) {
            throw ValidationException::withMessages(['items' => 'O item do faturamento não pode ser removido. Para mudar, desfaça o faturamento em Cartões a pagar.']);
        }
        $row = $input->items[$position];
        $charges = array_map(static fn (string $key): Money => Money::of($row[$key] ?? '0'), ['discount', 'freight', 'other_costs', 'other_expenses']);
        if ((int) $row['item_id'] !== $billed->itemId || (float) $row['quantity'] !== (float) $billed->quantity
            || Money::of($row['unit_price'])->cents !== Money::of($billed->unitPrice)->cents || ! Money::sum($charges)->isZero()) {
            throw ValidationException::withMessages([
                "items.{$position}.item_id" => 'O item do faturamento não pode ser alterado. Para mudar, desfaça o faturamento em Cartões a pagar.',
            ]);
        }
        $extras = array_diff_key($input->items, [$position => true]);
        abort_if(in_array($billed->id, array_map(intval(...), array_column($extras, 'id')), true), 404);
        if ($extras !== []) {
            return new EntryComposition([$billed, ...$this->compose->execute($context, EntryDirection::Payable, $input->withItems($extras), $entry)->items]);
        }
        if (! Money::sum(array_values($input->totals))->isZero() || $input->freightMode !== 'none') {
            throw ValidationException::withMessages(['items' => 'Inclua um item antes de informar frete, desconto ou acréscimo. O do faturamento não muda.']);
        }

        return new EntryComposition([$billed]);
    }
}
