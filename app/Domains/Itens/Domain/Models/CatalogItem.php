<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\Models;

use App\Domains\Auditoria\Domain\Concerns\AuditsChanges;
use App\Domains\Auditoria\Domain\Contracts\Auditable;
use App\Domains\Itens\Domain\DTOs\CreateItemDTO;
use App\Domains\Itens\Domain\DTOs\UpdateItemDTO;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $account_id
 * @property string $description
 * @property string $unit
 */
#[Fillable(['account_id', 'description', 'unit'])]
class CatalogItem extends Model implements Auditable
{
    use AuditsChanges;

    public static function auditType(): string
    {
        return 'catalog_item';
    }

    public static function auditedFields(): array
    {
        return ['account_id' => 'Conta', 'description' => 'Descrição', 'unit' => 'Unidade de medida'];
    }

    public function auditName(): string
    {
        return $this->description;
    }

    public static function register(CreateItemDTO $data, int $accountId): self
    {
        return new self([
            'account_id' => $accountId,
            'description' => $data->description,
            'unit' => $data->unit,
        ]);
    }

    public function revise(UpdateItemDTO $data): void
    {
        $this->fill(['description' => $data->description, 'unit' => $data->unit]);
    }
}
