<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $account_id
 * @property string $name
 * @property bool $active
 */
#[Fillable(['account_id', 'name', 'normalized_name', 'active'])]
class CardBrand extends Model implements Auditable
{
    use AuditsChanges;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public static function auditType(): string
    {
        return 'card-brand';
    }

    public static function auditedFields(): array
    {
        return ['account_id' => 'Conta', 'name' => 'Nome', 'active' => 'Situação'];
    }

    public static function unauditedFields(): array
    {
        return ['normalized_name' => 'Derivado do nome, sem informação própria.'];
    }

    public static function register(string $name, int $accountId): self
    {
        $brand = new self(['account_id' => $accountId]);
        $brand->rename($name);

        return $brand;
    }

    public function rename(string $name): void
    {
        $this->fill(['name' => NormalizedName::display($name), 'normalized_name' => NormalizedName::key($name)]);
    }
}
