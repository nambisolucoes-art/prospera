<?php

declare(strict_types=1);

namespace Database\Seeders\Items;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\CreateItemFinancialReferenceAction;
use App\Domains\Items\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;
use RuntimeException;

final class ChartOfAccountsSeeder extends Seeder
{
    use SeedsAccountScenario;

    private const NAMES = [
        'Vendas de mercadorias',
        'Receita de serviços',
        'Despesas administrativas',
        'Despesas operacionais',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Os dados sintéticos de desenvolvimento não podem ser gerados em produção.');
        }

        $this->actAsAccountAdministrator();

        try {
            $node = AccessNode::tenant($this->account()->id);
            $kind = FinancialReferenceKind::Plan;
            $create = app(CreateItemFinancialReferenceAction::class);
            $existing = ItemFinancialReference::where('account_id', $node->accountId)
                ->where('kind', $kind->value)
                ->where('analytical', true)
                ->whereIn('name', self::NAMES)
                ->pluck('name')
                ->all();

            foreach (array_diff(self::NAMES, $existing) as $name) {
                $data = CreateItemFinancialReferenceData::fromInput(['name' => $name, 'analytical' => true]);
                $create->execute($data, $node, $kind);
            }
        } finally {
            $this->stopActing();
        }
    }
}
