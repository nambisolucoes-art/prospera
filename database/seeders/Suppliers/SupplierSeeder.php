<?php

namespace Database\Seeders\Suppliers;

use App\Domains\People\Application\Actions\RegisterCommercialRelationAction;
use App\Domains\People\Application\Data\CommercialRelations\CommercialPersonChangesData;
use App\Domains\People\Application\Data\CommercialRelations\CommercialTagsData;
use App\Domains\People\Application\Data\CommercialRelations\RegisterCommercialRelationData;
use App\Domains\People\Application\Data\People\CreatePersonData;
use App\Domains\People\Domain\Enums\CommercialRole;
use App\Domains\People\Domain\Models\Person;
use App\Support\Contacts\ContactList;
use App\Support\Contacts\ContactType;
use Database\Seeders\Customers\CustomerSeeder;
use Database\Seeders\Support\FiscalDocuments;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/**
 * Fornecedores por empresa, com a mesma regra de Pessoas dos clientes. Uma Pessoa que já é cliente de uma
 * empresa vira fornecedora de outra pelo reaproveitamento do cadastro central, sem duplicá-lo.
 */
final class SupplierSeeder extends Seeder
{
    use SeedsAccountScenario;

    public function run(): void
    {
        $account = $this->account();

        foreach ($this->suppliers() as [$company, $additionalCompanies, $tags, $person]) {
            $this->actAsAccountAdministrator();

            $additionalCodes = array_map(
                fn (string $key): string => $this->companyByKey($key)->code,
                $additionalCompanies,
            );

            app(RegisterCommercialRelationAction::class)->execute(
                new RegisterCommercialRelationData(
                    role: CommercialRole::Supplier,
                    person: CreatePersonData::fromInput($person, $account->id),
                    tags: CommercialTagsData::fromInput($this->tagIds('suppliers', $tags)),
                    centralChanges: CommercialPersonChangesData::fromInput([], allowIdentificationChange: false),
                    additionalCompanies: $additionalCodes,
                ),
                $account,
                $this->companyByKey($company),
            );
        }

        $this->registerCustomerAsSupplier();

        $this->stopActing();
    }

    /** O restaurante cliente do supermercado fornece refeições prontas ao atacado. */
    private function registerCustomerAsSupplier(): void
    {
        $this->actAsAccountAdministrator();
        $account = $this->account();
        $document = FiscalDocuments::cnpj(CustomerSeeder::SHARED_PERSON_ROOT, '0001');

        $person = Person::where('account_id', $account->id)
            ->where('document', $document)
            ->firstOrFail();

        app(RegisterCommercialRelationAction::class)->execute(
            new RegisterCommercialRelationData(
                role: CommercialRole::Supplier,
                person: $person->id,
                tags: CommercialTagsData::fromInput($this->tagIds('suppliers', ['Entrega rápida'])),
                centralChanges: CommercialPersonChangesData::fromInput([], allowIdentificationChange: false),
                additionalCompanies: [],
            ),
            $account,
            $this->companyByKey(SeedCatalog::WHOLESALE_ROOT),
        );
    }

    /** @return list<array{0: string, 1: list<string>, 2: list<string>, 3: array<string, mixed>}> */
    private function suppliers(): array
    {
        $supermarket = SeedCatalog::SUPERMARKET_ROOT;
        $pharmacy = SeedCatalog::PHARMACY_ROOT;
        $wholesale = SeedCatalog::WHOLESALE_ROOT;

        return [
            [$supermarket, [$wholesale], ['Fornecedor homologado', 'Crítico para o estoque'], $this->organization(
                'Laticínios Vale Verde Ltda', 'Laticínios Vale Verde', '14725836', 'vendas@valeverde.test',
            )],
            [$supermarket, [], ['Entrega rápida'], $this->organization(
                'Hortifrúti Serra Fresca Ltda', 'Serra Fresca', '25836947', 'pedidos@serrafresca.test',
            )],
            [$supermarket, [$wholesale], ['Fornecedor homologado'], $this->organization(
                'Distribuidora Nordeste Alimentos S.A.', 'Nordeste Alimentos', '36947158',
                'comercial@nordestealimentos.test',
            )],
            [$supermarket, [], ['Importado'], $this->organization(
                'Importadora Atlântico Ltda', 'Atlântico Importados', '47158269', 'contato@atlantico.test',
            )],
            [$pharmacy, [], ['Fornecedor homologado', 'Crítico para o estoque'], $this->organization(
                'Farmadistribuidora Bahia Ltda', 'Farmadis Bahia', '58269371', 'pedidos@farmadis.test',
            )],
            [$pharmacy, [], ['Entrega rápida'], $this->organization(
                'Laboratório Vida Natural Ltda', 'Vida Natural', '69371482', 'comercial@vidanatural.test',
            )],
            [$wholesale, [], ['Fornecedor homologado'], $this->organization(
                'Embalagens Sertão Ltda', 'Embalagens Sertão', '71482593', 'vendas@embalagenssertao.test',
            )],
            [SeedCatalog::GROCERY_CPF_BASE, [$supermarket], [], [
                'person_type' => 'individual',
                'name' => 'Antônio Ferreira Gomes',
                'trade_name' => 'Ovos do Antônio',
                'document' => FiscalDocuments::cpf('890123457'),
                'contacts' => [
                    ContactList::entry(ContactType::Phone, '77988220001'),
                    ContactList::entry(ContactType::Whatsapp, '77988220001'),
                ],
                'address' => $this->address('Zona Rural'),
            ]],
            ...$this->supermarketSuppliers(),
        ];
    }

    /**
     * Mercadorias, contratos e serviços da empresa principal, usados em Contas a pagar, cartões e maquinetas.
     *
     * @return list<array{0: string, 1: list<string>, 2: list<string>, 3: array<string, mixed>}>
     */
    private function supermarketSuppliers(): array
    {
        $organizations = [
            ['Frigorífico Boi Forte Ltda', 'Boi Forte', '24605958', 'vendas@boiforte.test', ['Fornecedor homologado']],
            ['Bebidas Chapada Distribuidora Ltda', 'Bebidas Chapada', '25717069', 'pedidos@chapada.test', ['Entrega rápida']],
            ['Moinho Trigo Bom Ltda', 'Trigo Bom', '26828170', 'comercial@trigobom.test', []],
            ['Higiene Total Distribuidora Ltda', 'Higiene Total', '28939281', 'vendas@higienetotal.test', []],
            ['Plastibahia Embalagens Ltda', 'Plastibahia', '29040392', 'vendas@plastibahia.test', []],
            ['Companhia de Energia do Sudoeste S.A.', 'Energia Sudoeste', '30151403', 'contas@energiasudoeste.test', []],
            ['Águas do Planalto S.A.', 'Águas do Planalto', '32262514', 'faturas@aguasdoplanalto.test', []],
            ['Conecta Telecom Ltda', 'Conecta', '33373625', 'financeiro@conecta.test', []],
            ['Imobiliária Olívia Flores Ltda', 'Olívia Flores Imóveis', '34484736', 'locacao@oliviaflores.test', []],
            ['Prisma Assessoria Contábil Ltda', 'Prisma Contábil', '35595847', 'contato@prismacontabil.test', []],
            ['Sentinela Vigilância Ltda', 'Sentinela', '37606958', 'contratos@sentinela.test', []],
            ['Varejo Fácil Sistemas Ltda', 'Varejo Fácil', '38717069', 'cobranca@varejofacil.test', []],
            ['Seguradora Planalto S.A.', 'Planalto Seguros', '39828170', 'apolices@planaltoseguros.test', []],
            ['Rota do Sertão Transportes Ltda', 'Rota do Sertão', '40939281', 'fretes@rotadosertao.test', ['Entrega rápida']],
            ['Posto Avenida Combustíveis Ltda', 'Posto Avenida', '41040392', 'posto@postoavenida.test', []],
            ['Papelaria Central Ltda', 'Papelaria Central', '43151403', 'vendas@papelariacentral.test', []],
            ['Clique Publicidade Ltda', 'Clique Publicidade', '44262514', 'atendimento@clique.test', []],
            ['Refrigeração Polar Ltda', 'Refrigeração Polar', '45373625', 'servicos@polar.test', ['Crítico para o estoque']],
            ['Oficina Dois Irmãos Ltda', 'Dois Irmãos', '46484736', 'oficina@doisirmaos.test', []],
            ['Hotel Farol da Barra Ltda', 'Farol da Barra', '48595847', 'reservas@faroldabarra.test', []],
            ['Instituto Varejo em Foco Ltda', 'Varejo em Foco', '49606958', 'cursos@varejoemfoco.test', []],
            ['Administradora de Cartões Planalto S.A.', 'Cartões Planalto', '51717069', 'faturas@cartoesplanalto.test', []],
            ['Passa Fácil Pagamentos S.A.', 'Passa Fácil', '52828170', 'suporte@passafacil.test', []],
        ];
        $rows = array_values(array_map(fn (array $row): array => [
            SeedCatalog::SUPERMARKET_ROOT, [], $row[4], $this->organization($row[0], $row[1], $row[2], $row[3]),
        ], $organizations));

        // Folha, guias e tarifas não têm um fornecedor com CNPJ próprio no cenário.
        foreach ([SeedCatalog::PAYROLL, SeedCatalog::TAXES, SeedCatalog::BANK_FEES, SeedCatalog::PETTY_SUPPLIER] as $name) {
            $rows[] = [SeedCatalog::SUPERMARKET_ROOT, [], [], ['person_type' => 'company', 'name' => $name]];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function organization(string $name, string $tradeName, string $root, string $email): array
    {
        return [
            'person_type' => 'company',
            'name' => $name,
            'trade_name' => $tradeName,
            'document' => FiscalDocuments::cnpj($root, '0001'),
            'contacts' => [
                ContactList::entry(ContactType::Email, $email),
                ContactList::entry(ContactType::Phone, '7734'.substr($root, 0, 6)),
            ],
            'contact_name' => 'Representante comercial',
            'address' => $this->address('Distrito Industrial'),
        ];
    }

    /** @return array<string, string> */
    private function address(string $neighborhood): array
    {
        return [
            'postal_code' => '45001000',
            'street' => 'Avenida Industrial',
            'number' => (string) (200 + strlen($neighborhood) * 11),
            'neighborhood' => $neighborhood,
            'city' => 'Vitória da Conquista',
            'state' => 'BA',
        ];
    }
}
