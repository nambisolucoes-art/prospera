<?php

declare(strict_types=1);

namespace App\Domains\Itens\Domain\Models;

use App\Domains\Auditoria\Domain\Concerns\AuditsChanges;
use App\Domains\Auditoria\Domain\Contracts\Auditable;
use App\Domains\Itens\Domain\DTOs\CreateItemUnitDTO;
use App\Domains\Itens\Domain\DTOs\UpdateItemUnitDTO;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $account_id
 * @property string $name
 * @property string $code
 */
#[Fillable(['account_id', 'code', 'name', 'abbreviation'])]
class ItemUnit extends Model implements Auditable
{
    use AuditsChanges;

    public static function auditType(): string
    {
        return 'item_unit';
    }

    public static function auditedFields(): array
    {
        return ['account_id' => 'Conta', 'name' => 'Descrição', 'abbreviation' => 'Abreviatura'];
    }

    public static function unauditedFields(): array
    {
        return ['code' => 'Chave estável da unidade.'];
    }

    public static function register(CreateItemUnitDTO $data, int $accountId, string $code): self
    {
        return new self([
            'account_id' => $accountId, 'code' => $code, 'name' => $data->name, 'abbreviation' => $data->abbreviation,
        ]);
    }

    public function revise(UpdateItemUnitDTO $data): void
    {
        $this->fill(['name' => $data->name, 'abbreviation' => $data->abbreviation]);
    }

    public function ensureRemovable(): void
    {
        if (DB::table('items')->where('account_id', $this->account_id)->where('unit', $this->code)->exists()) {
            throw ValidationException::withMessages(['_form' => 'Esta unidade está em uso no cadastro de itens.']);
        }
    }
}
