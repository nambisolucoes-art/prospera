<?php

declare(strict_types=1);

namespace Database\Seeders\Items;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\ApplyFinancialRegistryTemplateAction;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;
use RuntimeException;

final class ChartOfAccountsSeeder extends Seeder
{
    use SeedsAccountScenario;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Os dados sintéticos de desenvolvimento não podem ser gerados em produção.');
        }

        $this->actAsAccountAdministrator();

        try {
            $node = AccessNode::tenant($this->account()->id);
            app(ApplyFinancialRegistryTemplateAction::class)->execute($node, FinancialReferenceKind::Plan);
        } finally {
            $this->stopActing();
        }
    }
}
