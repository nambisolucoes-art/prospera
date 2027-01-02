<?php

declare(strict_types=1);

namespace Database\Seeders\Finance;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\AccountTypes\AddFinancialAccountTypeSuggestionsAction;
use App\Domains\Finance\Application\Actions\AccountTypes\CreateFinancialAccountTypeAction;
use App\Domains\Finance\Application\Actions\CardBrands\AddCardBrandSuggestionsAction;
use App\Domains\Finance\Application\Actions\Parameters\UpdateFinancialParametersAction;
use App\Domains\Finance\Application\Actions\PaymentMethods\AddPaymentMethodSuggestionsAction;
use App\Domains\Finance\Application\Data\AccountTypes\CreateFinancialAccountTypeData;
use App\Domains\Finance\Application\Data\Parameters\UpdateFinancialParametersData;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use Database\Seeders\Support\FinancialRecords;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/** Tipos de conta, formas de pagamento e recebimento, bandeiras e a classificação de juros, multas e descontos. */
final class FinancialCatalogSeeder extends Seeder
{
    use SeedsAccountScenario;

    public function run(): void
    {
        $this->actAsAccountAdministrator();
        $node = AccessNode::tenant($this->account()->id);

        app(AddFinancialAccountTypeSuggestionsAction::class)->execute($node, array_column(CatalogSuggestions::accountTypes(), 'name'));
        app(CreateFinancialAccountTypeAction::class)->execute(CreateFinancialAccountTypeData::fromInput([
            'name' => 'Cofre', 'nature' => 'cash', 'requires_branch' => false, 'requires_number' => false,
        ]), $node);
        app(AddPaymentMethodSuggestionsAction::class)->execute($node, array_column(CatalogSuggestions::paymentMethods(), 'name'));
        app(AddCardBrandSuggestionsAction::class)->execute($node, CatalogSuggestions::cardBrands());

        $records = new FinancialRecords($node->accountId, $this->company(SeedCatalog::SUPERMARKET_ROOT)->id);
        $plans = [
            'commercial-discount-granted' => '4.2.4.5', 'financial-discount-granted' => '4.2.4.5',
            'interest-received' => '4.1.2.2', 'fine-received' => '4.1.2.2',
            'commercial-discount-obtained' => '4.1.2.3', 'financial-discount-obtained' => '4.1.2.3',
            'interest-paid' => '4.2.4.4', 'fine-paid' => '4.2.4.4', 'freight' => '4.2.3.2',
        ];
        app(UpdateFinancialParametersAction::class)->execute(UpdateFinancialParametersData::fromInput([
            'parameters' => array_map(static fn (string $code): array => ['plan_id' => $records->plan($code)], $plans),
        ]), $node);

        $this->stopActing();
    }
}
