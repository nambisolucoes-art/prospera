<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Cards\UpdateCardTerminalData;
use App\Domains\Finance\Application\Queries\Cards\CardTerminalRevision;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CardTerminal;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class UpdateCardTerminalAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private StoreCardTerminalAction $store,
        private CardTerminalRevision $revision,
    ) {}

    public function execute(UpdateCardTerminalData $data, AccessNode $node, int $id): CardTerminal
    {
        Gate::authorize('account.card-terminals.update', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node, $id): CardTerminal {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $context = $this->findContext->require($node->accountId);
                $terminal = CardTerminal::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
                if ($this->revision->execute($id) !== $data->revision) {
                    throw new ConflictHttpException('Esta maquineta mudou depois que você a abriu. Carregue a versão atual para continuar.');
                }

                return $this->store->execute($context, $data->terminal, $terminal);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma maquineta ou conta com este nome.']);
        }
    }
}
