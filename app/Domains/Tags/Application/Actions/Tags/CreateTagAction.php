<?php

declare(strict_types=1);

namespace App\Domains\Tags\Application\Actions\Tags;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Platform\Domain\Models\Client;
use App\Domains\Tags\Application\Data\Tags\CreateTagData;
use App\Domains\Tags\Domain\DTOs\Tags\CreateTagDTO;
use App\Domains\Tags\Domain\Models\Tag;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/** Cadastra uma etiqueta comercial da conta. Cadastrar já inativa exige também a permissão de inativar. */
final readonly class CreateTagAction
{
    /** @throws AuthorizationException */
    public function execute(CreateTagData $data, int $accountId): void
    {
        AuditLog::transaction(function () use ($data, $accountId): void {
            Client::whereKey($accountId)
                ->lockForUpdate()
                ->firstOrFail();

            // Cada slug fica literal na chamada para que permissions:sync o descubra.
            if (! $data->active) {
                Gate::authorize('account.tags.deactivate');
            }

            $tagDTO = new CreateTagDTO(
                name: $data->name,
                module: $data->module,
                color: $data->color,
                active: $data->active,
            );

            $tag = Tag::register($tagDTO, $accountId);
            $tag->saveOrFail();
        });
    }
}
