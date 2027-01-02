<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Database\Query\Builder;

/** Cheques que uma baixa pode usar: recebidos de terceiro ainda livres, ou próprios livres e de terceiro em carteira para pagar. */
final readonly class AvailableChecksQuery
{
    public const LIMIT = 50;

    public function __construct(private CheckSourceQuery $source, private CheckPresenter $presenter) {}

    /**
     * @param  'receipt'|'payment'  $use
     * @return list<array<string,mixed>>
     */
    public function execute(FinanceContext $context, string $use, string $search): array
    {
        $needle = '%'.addcslashes(trim($search), '%_\\').'%';
        $registered = CheckStatus::Registered->value;

        return array_values($this->source->execute($context->companyId)
            ->when($use === 'receipt', fn (Builder $query) => $query
                ->where('checks.kind', CheckKind::ThirdParty->value)->where('checks.status', $registered))
            ->when($use === 'payment', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where(fn (Builder $own) => $own->where('checks.kind', CheckKind::Own->value)->where('checks.status', $registered))
                ->orWhere('checks.status', CheckStatus::InHand->value)))
            ->when(trim($search) !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('checks.number', $needle)->orWhereLike('checks.holder', $needle)->orWhereLike('person.name', $needle)))
            ->orderBy('checks.good_on')->orderBy('checks.id')->limit(self::LIMIT)
            ->get(CheckSourceQuery::columns())
            ->map(fn (\stdClass $row): array => $this->presenter->row($row, []))->all());
    }
}
