<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Cards\CreateCardTerminalData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CardTerminal;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateCardTerminalAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private StoreCardTerminalAction $store,
    ) {}

    public function execute(CreateCardTerminalData $data, AccessNode $node): CardTerminal
    {
        Gate::authorize('account.card-terminals.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): CardTerminal {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $context = $this->findContext->require($node->accountId);

                return $this->store->execute($context, $data->terminal, null);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma maquineta ou conta com este nome.']);
        }
    }
}
