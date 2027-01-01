<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Banks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Banks\CreateBankData;
use App\Domains\Finance\Domain\DTOs\BankDTO;
use App\Domains\Finance\Domain\Models\Bank;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateBankAction
{
    public function execute(CreateBankData $data, AccessNode $node): Bank
    {
        Gate::authorize('account.banks.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): Bank {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new BankDTO($data->name, $data->code);
                $listed = $data->code === null ? null
                    : Bank::query()->whereNull('account_id')->where('code', $data->code)->value('name');
                if ($listed !== null) {
                    throw ValidationException::withMessages(['code' => 'Este código já está no catálogo: '.rtrim($listed, '.').'.']);
                }
                $record = Bank::register($dto, $node->accountId);
                $record->saveOrFail();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um banco seu com este nome.']);
        }
    }
}
