<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CardBrands;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\CardBrands\UpdateCardBrandData;
use App\Domains\Finance\Domain\Models\CardBrand;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateCardBrandAction
{
    public function execute(UpdateCardBrandData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.card-brands.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $record = CardBrand::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
                $record->rename($data->name);
                if ($record->isDirty()) {
                    $record->saveOrFail();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma bandeira com este nome.']);
        }
    }
}
