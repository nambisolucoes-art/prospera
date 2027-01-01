<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\CorporateCards\UpdateCorporateCardData;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateCardRevision;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class UpdateCorporateCardAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private StoreCorporateCardAction $store,
        private CorporateCardRevision $revision,
    ) {}

    public function execute(UpdateCorporateCardData $data, AccessNode $node, int $id): CorporateCard
    {
        Gate::authorize('account.corporate-cards.update', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node, $id): CorporateCard {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $context = $this->findContext->require($node->accountId);
                $card = CorporateCard::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
                if ($this->revision->execute($id) !== $data->revision) {
                    throw new ConflictHttpException('Este cartão mudou depois que você o abriu. Carregue a versão atual para continuar.');
                }

                return $this->store->execute($context, $data->card, $card);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um cartão com este nome e final.']);
        }
    }
}
