<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\CorporateCards\CreateCorporateCardData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateCorporateCardAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private StoreCorporateCardAction $store,
    ) {}

    public function execute(CreateCorporateCardData $data, AccessNode $node): CorporateCard
    {
        Gate::authorize('account.corporate-cards.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): CorporateCard {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $context = $this->findContext->require($node->accountId);

                return $this->store->execute($context, $data->card, null);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um cartão com este nome e final.']);
        }
    }
}
