<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CardBrands;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\CardBrands\CreateCardBrandData;
use App\Domains\Finance\Domain\Models\CardBrand;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateCardBrandAction
{
    public function execute(CreateCardBrandData $data, AccessNode $node): CardBrand
    {
        Gate::authorize('account.card-brands.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): CardBrand {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $record = CardBrand::register($data->name, $node->accountId);
                $record->saveOrFail();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma bandeira com este nome.']);
        }
    }
}
