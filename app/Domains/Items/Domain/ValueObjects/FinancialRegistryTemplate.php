<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\ValueObjects;

use App\Domains\Items\Domain\Enums\FinancialReferenceKind;

final class FinancialRegistryTemplate
{
    private const PLAN = [
        '1' => ['name' => 'ATIVO', 'analytical' => false, 'nature' => 'asset'],
        '1.1' => ['name' => 'Ativo Circulante', 'analytical' => false],
        '1.1.1' => ['name' => 'Disponibilidades', 'analytical' => false],
        '1.1.1.1' => ['name' => 'Caixa', 'analytical' => true],
        '1.1.1.2' => ['name' => 'Bancos Conta Movimento', 'analytical' => true],
        '1.1.2' => ['name' => 'Direitos a Receber', 'analytical' => false],
        '1.1.2.1' => ['name' => 'Clientes', 'analytical' => true],
        '1.2' => ['name' => 'Ativo Não Circulante', 'analytical' => false],
        '1.2.1' => ['name' => 'Imobilizado', 'analytical' => false],
        '1.2.1.1' => ['name' => 'Máquinas e Equipamentos', 'analytical' => true],
        '1.2.1.2' => ['name' => 'Móveis e Utensílios', 'analytical' => true],
        '2' => ['name' => 'PASSIVO', 'analytical' => false, 'nature' => 'liability'],
        '2.1' => ['name' => 'Passivo Circulante', 'analytical' => false],
        '2.1.1' => ['name' => 'Obrigações', 'analytical' => false],
        '2.1.1.1' => ['name' => 'Fornecedores', 'analytical' => true],
        '2.1.1.2' => ['name' => 'Salários a Pagar', 'analytical' => true],
        '2.2' => ['name' => 'Passivo Não Circulante', 'analytical' => false],
        '2.2.1' => ['name' => 'Empréstimos a Longo Prazo', 'analytical' => false],
        '2.2.1.1' => ['name' => 'Financiamentos', 'analytical' => true],
        '3' => ['name' => 'PATRIMÔNIO LÍQUIDO', 'analytical' => false, 'nature' => 'equity'],
        '3.1' => ['name' => 'Patrimônio Social', 'analytical' => false],
        '3.1.1' => ['name' => 'Patrimônio Social da Entidade', 'analytical' => true],
        '4' => ['name' => 'RESULTADO', 'analytical' => false, 'nature' => 'result'],
        '4.1' => ['name' => 'RECEITAS', 'analytical' => false, 'result_classification' => 'revenue'],
        '4.1.1' => ['name' => 'Receitas Operacionais', 'analytical' => false],
        '4.1.1.1' => ['name' => 'Mensalidades de Associados', 'analytical' => true],
        '4.1.1.2' => ['name' => 'Receita de Serviços', 'analytical' => true],
        '4.2' => ['name' => 'DESPESAS', 'analytical' => false, 'result_classification' => 'expense'],
        '4.2.1' => ['name' => 'Despesas Administrativas', 'analytical' => false],
        '4.2.1.1' => ['name' => 'Energia Elétrica', 'analytical' => true],
        '4.2.1.2' => ['name' => 'Internet', 'analytical' => true],
        '4.2.1.3' => ['name' => 'Material de Escritório', 'analytical' => true],
        '4.3' => ['name' => 'CUSTOS', 'analytical' => false, 'result_classification' => 'cost'],
        '4.3.1' => ['name' => 'Custos dos Serviços Prestados', 'analytical' => false],
        '4.3.1.1' => ['name' => 'Serviços de Terceiros', 'analytical' => true],
    ];

    /** Finalidade técnica por código do modelo, gravada ao aplicar. */
    public const PURPOSES = ['1.1.1.1' => 'cash'];

    private const CENTERS = [
        '1' => ['name' => 'CENTROS DE CUSTOS', 'analytical' => false],
        '1.1' => ['name' => 'Administrativo', 'analytical' => false],
        '1.1.1' => ['name' => 'Financeiro', 'analytical' => true],
        '1.1.2' => ['name' => 'Recursos Humanos', 'analytical' => true],
        '1.2' => ['name' => 'Comercial', 'analytical' => false],
        '1.2.1' => ['name' => 'Vendas', 'analytical' => true],
        '1.2.2' => ['name' => 'Relacionamento com Associados', 'analytical' => true],
        '1.3' => ['name' => 'Eventos', 'analytical' => false],
        '1.3.1' => ['name' => 'Cursos e Palestras', 'analytical' => true],
        '1.4' => ['name' => 'Operações', 'analytical' => false],
        '1.4.1' => ['name' => 'Serviços aos Associados', 'analytical' => true],
    ];

    /** @return array<int|string, array{name:string, analytical:bool, nature?:string, result_classification?:string}> */
    public static function entries(FinancialReferenceKind $kind): array
    {
        return $kind === FinancialReferenceKind::Plan ? self::PLAN : self::CENTERS;
    }
}
