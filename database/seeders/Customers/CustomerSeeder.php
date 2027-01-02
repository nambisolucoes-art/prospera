<?php

namespace Database\Seeders\Customers;

use App\Domains\People\Application\Actions\RegisterCommercialRelationAction;
use App\Domains\People\Application\Data\CommercialRelations\CommercialPersonChangesData;
use App\Domains\People\Application\Data\CommercialRelations\CommercialTagsData;
use App\Domains\People\Application\Data\CommercialRelations\RegisterCommercialRelationData;
use App\Domains\People\Application\Data\People\CreatePersonData;
use App\Domains\People\Domain\Enums\CommercialRole;
use App\Support\Contacts\ContactList;
use App\Support\Contacts\ContactType;
use Database\Seeders\Support\FiscalDocuments;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/**
 * Clientes por empresa. Os dados centrais ficam na Pessoa da conta; a relação comercial guarda só o vínculo
 * com a empresa e as etiquetas. Um mesmo cliente pode atender a mais de uma empresa sem duplicar a Pessoa.
 */
final class CustomerSeeder extends Seeder
{
    use SeedsAccountScenario;

    /** Cliente que também é fornecedor no SupplierSeeder: a Pessoa é reaproveitada pelo documento. */
    public const SHARED_PERSON_ROOT = '50417293';

    public function run(): void
    {
        $account = $this->account();

        foreach ($this->customers() as [$company, $additionalCompanies, $tags, $person]) {
            $this->actAsAccountAdministrator();

            $additionalCodes = array_map(
                fn (string $key): string => $this->companyByKey($key)->code,
                $additionalCompanies,
            );

            app(RegisterCommercialRelationAction::class)->execute(
                new RegisterCommercialRelationData(
                    role: CommercialRole::Customer,
                    person: CreatePersonData::fromInput($person, $account->id),
                    tags: CommercialTagsData::fromInput($this->tagIds('customers', $tags)),
                    centralChanges: CommercialPersonChangesData::fromInput([], allowIdentificationChange: false),
                    additionalCompanies: $additionalCodes,
                ),
                $account,
                $this->companyByKey($company),
            );
        }

        $this->stopActing();
    }

    /** @return list<array{0: string, 1: list<string>, 2: list<string>, 3: array<string, mixed>}> */
    private function customers(): array
    {
        $supermarket = SeedCatalog::SUPERMARKET_ROOT;
        $pharmacy = SeedCatalog::PHARMACY_ROOT;
        $wholesale = SeedCatalog::WHOLESALE_ROOT;
        $grocery = SeedCatalog::GROCERY_CPF_BASE;

        return [
            [$supermarket, [$pharmacy], ['Cliente VIP', 'Fidelidade'], $this->individual(
                'Mariana Costa Lopes', '123456780', 'mariana.lopes@cliente.test', '77988110001', 'Candeias',
            )],
            [$supermarket, [], ['Fidelidade'], $this->individual(
                'Rafael Santos Pinheiro', '234567891', 'rafael.pinheiro@cliente.test', '77988110002', 'Centro',
            )],
            [$supermarket, [], [], $this->individual(
                'Luciana Ferreira Dias', '345678902', null, '77988110003', 'Recreio',
            )],
            [$supermarket, [$wholesale], ['Compra no atacado'], $this->organization(
                'Restaurante Sabor da Serra Ltda', 'Sabor da Serra', self::SHARED_PERSON_ROOT,
                'compras@sabordaserra.test', '7734260001',
            )],
            [$supermarket, [], ['Inadimplente'], $this->individual(
                'Paulo Henrique Batista', '456789013', 'paulo.batista@cliente.test', '77988110005', 'Brasil',
            )],
            [$pharmacy, [], ['Cliente VIP'], $this->individual(
                'Teresa Almeida Prado', '567890124', 'teresa.prado@cliente.test', '77988110006', 'Felícia',
            )],
            [$pharmacy, [], [], $this->individual(
                'Otávio Ramos Neto', '678901235', null, '77988110007', 'Jurema',
            )],
            [$pharmacy, [], ['Fidelidade'], $this->organization(
                'Clínica Bem Viver Ltda', 'Clínica Bem Viver', '61829374',
                'administrativo@bemviver.test', '7734270002',
            )],
            [$wholesale, [], ['Compra no atacado', 'Cliente VIP'], $this->organization(
                'Mercadinho Boa Vista Ltda', 'Mercadinho Boa Vista', '72930485',
                'contato@mercadinhoboavista.test', '7734280003',
            )],
            [$wholesale, [], ['Compra no atacado'], $this->organization(
                'Padaria Pão de Ouro Ltda', 'Padaria Pão de Ouro', '83041596',
                'pedidos@paodeouro.test', '7734280004',
            )],
            [$grocery, [], [], $this->individual(
                'Sebastião Moura', '789012346', null, '77988110011', 'Recreio',
            )],
            ...$this->supermarketCustomers(),
        ];
    }

    /**
     * Quem compra a prazo na empresa principal e aparece em Contas a receber.
     *
     * @return list<array{0: string, 1: list<string>, 2: list<string>, 3: array<string, mixed>}>
     */
    private function supermarketCustomers(): array
    {
        $organizations = [
            ['Hotel Serra Azul Ltda', 'Hotel Serra Azul', '10482736', 'compras@serraazul.test', ['Cliente VIP']],
            ['Escola Pequeno Saber Ltda', 'Pequeno Saber', '11593847', 'cantina@pequenosaber.test', []],
            ['Buffet Festa Boa Ltda', 'Festa Boa', '12604958', 'cozinha@festaboa.test', ['Fidelidade']],
            ['Construtora Planalto Baiano Ltda', 'Planalto Baiano', '13716069', 'obras@planaltobaiano.test', []],
            ['Lanchonete Ponto Certo Ltda', 'Ponto Certo', '15827170', 'ponto@pontocerto.test', ['Fidelidade']],
            ['Pousada Recanto das Flores Ltda', 'Recanto das Flores', '16938281', 'reservas@recanto.test', []],
            ['Churrascaria Brasa Viva Ltda', 'Brasa Viva', '17049392', 'gerencia@brasaviva.test', ['Inadimplente']],
            ['Creche Mundo Feliz', 'Mundo Feliz', '19150403', 'secretaria@mundofeliz.test', []],
            ['Clínica Vida Plena Ltda', 'Vida Plena', '20261514', 'copa@vidaplena.test', []],
            ['Condomínio Jardim Europa', 'Jardim Europa', '21372625', 'sindico@jardimeuropa.test', []],
            ['Associação dos Feirantes do Sudoeste', 'Feirantes do Sudoeste', '22483736', 'contato@feirantes.test', []],
            ['Academia Corpo em Movimento Ltda', 'Corpo em Movimento', '23594847', 'adm@corpoemmovimento.test', []],
        ];
        $individuals = [
            ['Juliana Andrade Rocha', '901234568', 'juliana.rocha@cliente.test', 'Candeias', ['Fidelidade']],
            ['Marcos Vinícius Teles', '112345670', 'marcos.teles@cliente.test', 'Recreio', []],
            ['Cláudia Regina Barreto', '213456781', 'claudia.barreto@cliente.test', 'Centro', ['Fidelidade']],
            ['Fernando Araújo Matos', '314567892', null, 'Brasil', []],
        ];
        $rows = [[SeedCatalog::SUPERMARKET_ROOT, [], [], [
            'person_type' => 'individual', 'name' => SeedCatalog::COUNTER_CUSTOMER,
        ]]];

        foreach ($organizations as $index => [$name, $tradeName, $root, $email, $tags]) {
            $phone = '77343100'.str_pad((string) ($index + 10), 2, '0', STR_PAD_LEFT);
            $rows[] = [SeedCatalog::SUPERMARKET_ROOT, [], $tags, $this->organization($name, $tradeName, $root, $email, $phone)];
        }

        foreach ($individuals as $index => [$name, $cpfBase, $email, $neighborhood, $tags]) {
            $phone = '779881200'.str_pad((string) ($index + 10), 2, '0', STR_PAD_LEFT);
            $rows[] = [SeedCatalog::SUPERMARKET_ROOT, [], $tags, $this->individual($name, $cpfBase, $email, $phone, $neighborhood)];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function individual(
        string $name,
        string $cpfBase,
        ?string $email,
        string $phone,
        string $neighborhood,
    ): array {
        return [
            'person_type' => 'individual',
            'name' => $name,
            'document' => FiscalDocuments::cpf($cpfBase),
            'contacts' => [
                ...($email === null ? [] : [ContactList::entry(ContactType::Email, $email)]),
                ContactList::entry(ContactType::Phone, $phone),
                ContactList::entry(ContactType::Whatsapp, $phone),
            ],
            'address' => $this->address($neighborhood),
        ];
    }

    /** @return array<string, mixed> */
    private function organization(string $name, string $tradeName, string $root, string $email, string $phone): array
    {
        return [
            'person_type' => 'company',
            'name' => $name,
            'trade_name' => $tradeName,
            'document' => FiscalDocuments::cnpj($root, '0001'),
            'contacts' => [
                ContactList::entry(ContactType::Email, $email),
                ContactList::entry(ContactType::Phone, $phone),
            ],
            'contact_name' => 'Setor de compras',
            'address' => $this->address('Centro'),
        ];
    }

    /** @return array<string, string> */
    private function address(string $neighborhood): array
    {
        return [
            'postal_code' => '45000900',
            'street' => 'Rua das Flores',
            'number' => (string) (100 + strlen($neighborhood) * 7),
            'neighborhood' => $neighborhood,
            'city' => 'Vitória da Conquista',
            'state' => 'BA',
        ];
    }
}
