<?php

declare(strict_types=1);

namespace Database\Seeders\Finance;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Accounts\CreateFinancialAccountAction;
use App\Domains\Finance\Application\Data\Accounts\CreateFinancialAccountData;
use Database\Seeders\Support\FinancialRecords;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/** Contas financeiras da empresa principal. O Fundo Fixo já nasce com a conta e continua em uso. */
final class FinancialAccountSeeder extends Seeder
{
    use SeedsAccountScenario;

    public function run(): void
    {
        $this->actAsAccountAdministrator();
        $node = AccessNode::tenant($this->account()->id);
        $records = new FinancialRecords($node->accountId, $this->company(SeedCatalog::SUPERMARKET_ROOT)->id);

        foreach ($this->accounts() as [$name, $type, $plan, $purpose, $bank]) {
            app(CreateFinancialAccountAction::class)->execute(CreateFinancialAccountData::fromInput([
                'name' => $name, 'type_id' => $records->accountType($type), 'plan_id' => $records->plan($plan),
                'purpose' => $purpose, 'allows_negative' => false,
                ...($bank === null ? [] : [
                    'bank_id' => $records->bank($bank[0]), 'branch' => $bank[1], 'branch_digit' => $bank[2],
                    'number' => $bank[3], 'number_digit' => $bank[4],
                ]),
            ]), $node);
        }

        $this->stopActing();
    }

    /** @return list<array{string,string,string,string,?array{string,?string,?string,?string,?string}}> */
    private function accounts(): array
    {
        return [
            [SeedCatalog::STORE_CASH, 'Caixa', '1.1.1.1', 'Dinheiro das vendas do dia, recolhido ao cofre', null],
            [SeedCatalog::VAULT, 'Cofre', '1.1.1.3', 'Dinheiro à espera do carro-forte', null],
            [SeedCatalog::MAIN_BANK, 'Conta corrente', '1.1.1.2', 'Pix dos clientes, boletos recebidos e contas de consumo',
                ['001', '2841', '7', '45120', '3']],
            [SeedCatalog::SUPPLIER_BANK, 'Conta corrente', '1.1.1.2', 'Folha e boletos de fornecedores', ['341', '0873', null, '27465', '1']],
            [SeedCatalog::CARD_BANK, 'Conta corrente', '1.1.1.2', 'Depósitos das vendas no cartão', ['756', '3021', null, '118834', '0']],
            [SeedCatalog::WALLET, 'Carteira digital', '1.1.1.6', 'Vendas da maquineta de entregas', ['323', null, null, null, null]],
            [SeedCatalog::SAVINGS, 'Conta poupança', '1.1.1.4', 'Reserva mensal para o décimo terceiro', ['104', '0079', null, '90112', '8']],
            [SeedCatalog::INVESTMENT, 'Aplicação', '1.1.1.5', 'Sobra de caixa aplicada com resgate diário', ['341', null, null, null, null]],
        ];
    }
}
