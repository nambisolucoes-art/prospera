<?php

declare(strict_types=1);

namespace App\Domains\Platform\Application\Actions\Accounts;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Platform\Application\Data\Accounts\UpdateAccountData;
use App\Domains\Platform\Domain\DTOs\Accounts\UpdateAccountDTO;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** Edição de uma conta pela plataforma. */
final readonly class UpdateAccountAction
{
    /** @throws ValidationException */
    public function execute(UpdateAccountData $data, Client $client): void
    {
        AuditLog::transaction(function () use ($data, $client): void {
            $accountDTO = new UpdateAccountDTO(
                name: $data->name,
                email: $data->email,
                plan: $data->plan,
                personType: $data->personType,
                document: $data->document,
                active: $data->active,
                details: $data->details,
            );

            $client->revise($accountDTO);

            try {
                $client->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'document' => 'Já existe uma conta com este documento.',
                ]);
            }
        });
    }
}
