<?php

declare(strict_types=1);

namespace Database\Seeders\Items;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\ApplyFinancialRegistryTemplateAction;
use App\Domains\Items\Application\Actions\CreateItemFinancialReferenceAction;
use App\Domains\Items\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Plano de contas: o modelo padrão e, dentro dele, as contas que um supermercado usa no dia a dia. */
final class ChartOfAccountsSeeder extends Seeder
{
    use SeedsAccountScenario;

    /** Código => nome. A natureza vem do grupo superior; grupo novo é o que tem filhos nesta lista. */
    private const ADDITIONS = [
        '1.1.1.3' => 'Cofre da Tesouraria',
        '1.1.1.4' => 'Conta Poupança',
        '1.1.1.5' => 'Aplicações Financeiras',
        '1.1.1.6' => 'Carteiras Digitais',
        '1.1.2.2' => 'Cartões a Receber',
        '1.1.2.3' => 'Adiantamentos a Fornecedores',
        '1.2.1.3' => 'Veículos',
        '1.2.1.4' => 'Equipamentos de Informática',
        '2.1.1.3' => 'Cartões de Crédito a Pagar',
        '2.1.1.4' => 'Tributos a Recolher',
        '4.1.1.3' => 'Vendas no Balcão',
        '4.1.1.4' => 'Vendas para Empresas',
        '4.1.2' => 'Outras Receitas',
        '4.1.2.1' => 'Aluguel de Espaços',
        '4.1.2.2' => 'Juros e Multas Recebidos',
        '4.1.2.3' => 'Descontos Obtidos',
        '4.2.1.4' => 'Água e Esgoto',
        '4.2.1.5' => 'Aluguel de Imóveis',
        '4.2.1.6' => 'Serviços Contábeis',
        '4.2.1.7' => 'Sistemas e Licenças',
        '4.2.1.8' => 'Segurança Patrimonial',
        '4.2.1.9' => 'Limpeza e Higiene',
        '4.2.1.10' => 'Seguros',
        '4.2.1.11' => 'Copa e Pequenas Despesas',
        '4.2.2' => 'Despesas com Pessoal',
        '4.2.2.1' => 'Salários',
        '4.2.2.2' => 'Encargos Sociais',
        '4.2.2.3' => 'Benefícios',
        '4.2.2.4' => 'Treinamentos',
        '4.2.3' => 'Despesas Comerciais',
        '4.2.3.1' => 'Publicidade e Propaganda',
        '4.2.3.2' => 'Fretes e Entregas',
        '4.2.3.3' => 'Combustíveis',
        '4.2.3.4' => 'Viagens e Hospedagens',
        '4.2.4' => 'Despesas Financeiras',
        '4.2.4.1' => 'Tarifas Bancárias',
        '4.2.4.2' => 'Taxas de Maquinetas',
        '4.2.4.3' => 'Faturas de Cartão de Crédito',
        '4.2.4.4' => 'Juros e Multas Pagos',
        '4.2.4.5' => 'Descontos Concedidos',
        '4.2.5' => 'Manutenção',
        '4.2.5.1' => 'Manutenção de Equipamentos',
        '4.2.5.2' => 'Manutenção de Veículos',
        '4.2.6' => 'Despesas Tributárias',
        '4.2.6.1' => 'Impostos e Taxas',
        '4.3.2' => 'Custo das Mercadorias Vendidas',
        '4.3.2.1' => 'Mercearia',
        '4.3.2.2' => 'Hortifrúti',
        '4.3.2.3' => 'Frios e Laticínios',
        '4.3.2.4' => 'Carnes',
        '4.3.2.5' => 'Bebidas',
        '4.3.2.6' => 'Produtos de Limpeza',
        '4.3.2.7' => 'Embalagens',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Os dados sintéticos de desenvolvimento não podem ser gerados em produção.');
        }

        $this->actAsAccountAdministrator();

        try {
            $node = AccessNode::tenant($this->account()->id);
            app(ApplyFinancialRegistryTemplateAction::class)->execute($node, FinancialReferenceKind::Plan);

            foreach (self::ADDITIONS as $code => $name) {
                app(CreateItemFinancialReferenceAction::class)->execute(CreateItemFinancialReferenceData::fromInput([
                    'code' => (string) $code, 'name' => $name, 'analytical' => ! isset(self::ADDITIONS[$code.'.1']),
                ]), $node, FinancialReferenceKind::Plan);
            }
        } finally {
            $this->stopActing();
        }
    }
}
