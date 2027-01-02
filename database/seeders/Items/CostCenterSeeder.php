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

/** Centros de custos: o modelo padrão e os setores do supermercado, nos grupos que já existem. */
final class CostCenterSeeder extends Seeder
{
    use SeedsAccountScenario;

    private const ADDITIONS = [
        '1.1.3' => 'Tecnologia da Informação',
        '1.1.4' => 'Manutenção e Patrimônio',
        '1.2.3' => 'Marketing',
        '1.2.4' => 'Frente de Caixa',
        '1.2.5' => 'Vendas para Empresas',
        '1.3.2' => 'Ações Promocionais',
        '1.4.2' => 'Estoque e Recebimento',
        '1.4.3' => 'Entregas',
        '1.4.4' => 'Açougue e Padaria',
        '1.4.5' => 'Hortifrúti',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Os dados sintéticos de desenvolvimento não podem ser gerados em produção.');
        }

        $this->actAsAccountAdministrator();

        try {
            $node = AccessNode::tenant($this->account()->id);
            app(ApplyFinancialRegistryTemplateAction::class)->execute($node, FinancialReferenceKind::Center);

            foreach (self::ADDITIONS as $code => $name) {
                app(CreateItemFinancialReferenceAction::class)->execute(CreateItemFinancialReferenceData::fromInput([
                    'code' => (string) $code, 'name' => $name, 'analytical' => true,
                ]), $node, FinancialReferenceKind::Center);
            }
        } finally {
            $this->stopActing();
        }
    }
}
