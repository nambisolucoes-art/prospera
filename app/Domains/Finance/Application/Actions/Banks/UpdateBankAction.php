<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Banks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Banks\UpdateBankData;
use App\Domains\Finance\Domain\DTOs\BankDTO;
use App\Domains\Finance\Domain\Models\Bank;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateBankAction
{
    public function execute(UpdateBankData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.banks.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new BankDTO($data->name, $data->code);
                $listed = $data->code === null ? null
                    : Bank::query()->whereNull('account_id')->where('code', $data->code)->value('name');
                if ($listed !== null) {
                    throw ValidationException::withMessages(['code' => 'Este código já está no catálogo: '.rtrim($listed, '.').'.']);
                }
                $record = Bank::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
                $record->revise($dto);
                if ($record->isDirty()) {
                    $record->saveOrFail();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um banco seu com este nome.']);
        }
    }
}
