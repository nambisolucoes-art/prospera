<?php

declare(strict_types=1);

namespace Database\Seeders\Finance;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Cards\CreateCardTerminalAction;
use App\Domains\Finance\Application\Actions\CorporateCards\CreateCorporateCardAction;
use App\Domains\Finance\Application\Data\Cards\CreateCardTerminalData;
use App\Domains\Finance\Application\Data\CorporateCards\CreateCorporateCardData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use Database\Seeders\Support\FinancialRecords;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/** Maquinetas que recebem dos clientes e cartões de crédito que a empresa usa para comprar. */
final class CardSeeder extends Seeder
{
    use SeedsAccountScenario;

    public function run(): void
    {
        $this->actAsAccountAdministrator();
        $node = AccessNode::tenant($this->account()->id);
        $records = new FinancialRecords($node->accountId, $this->company(SeedCatalog::SUPERMARKET_ROOT)->id);

        foreach ([
            [SeedCatalog::STORE_TERMINAL, 'PF-204871', SeedCatalog::CARD_BANK, '1.19', '2.89', '3.49', '3.99', '1.2.4'],
            [SeedCatalog::DELIVERY_TERMINAL, 'PF-318256', SeedCatalog::WALLET, '1.39', '3.19', '3.89', '4.49', '1.4.3'],
        ] as [$name, $number, $account, $debit, $credit, $short, $long, $center]) {
            app(CreateCardTerminalAction::class)->execute(CreateCardTerminalData::fromInput([
                'name' => $name, 'number' => $number, 'plan_id' => $records->plan('1.1.2.2'),
                'settlement_account_id' => $records->account($account), 'debit_days' => 1,
                'first_unit' => 'days', 'first_count' => 30, 'next_unit' => 'months', 'fees_enabled' => true,
                'fixed_fee' => '0.00', 'debit_rate' => $debit, 'credit_rate' => $credit,
                'rates' => [['to' => 6, 'percent' => $short], ['to' => 12, 'percent' => $long]],
                'supplier_id' => $records->counterparty(EntryDirection::Payable, 'Passa Fácil'),
                'fee_plan_id' => $records->plan('4.2.4.2'), 'fee_center_id' => $records->center($center),
            ], ['plan' => true, 'center' => true]), $node);
        }

        foreach ([
            [SeedCatalog::OFFICE_CARD, '4821', 'Visa', 25, 5, SeedCatalog::MAIN_BANK],
            [SeedCatalog::OPERATIONS_CARD, '7350', 'Mastercard', 10, 20, SeedCatalog::SUPPLIER_BANK],
        ] as [$name, $digits, $brand, $closing, $due, $account]) {
            app(CreateCorporateCardAction::class)->execute(CreateCorporateCardData::fromInput([
                'name' => $name, 'last_digits' => $digits, 'brand_id' => $records->brand($brand),
                'supplier_id' => $records->counterparty(EntryDirection::Payable, 'Cartões Planalto'),
                'item_id' => $records->item(SeedCatalog::CARD_BILL_ITEM), 'closing_day' => $closing, 'due_day' => $due,
                'payment_account_id' => $records->account($account), 'plan_id' => $records->plan('2.1.1.3'),
            ]), $node);
        }

        $this->stopActing();
    }
}
