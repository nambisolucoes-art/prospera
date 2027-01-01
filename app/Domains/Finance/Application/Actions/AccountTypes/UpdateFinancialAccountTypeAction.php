<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\AccountTypes;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\AccountTypes\UpdateFinancialAccountTypeData;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateFinancialAccountTypeAction
{
    public function execute(UpdateFinancialAccountTypeData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.financial-account-types.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new FinancialAccountTypeDTO($data->name, $data->nature, $data->requiresBranch, $data->requiresNumber);
                $record = FinancialAccountType::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
                $record->revise($dto);
                if ($record->isDirty()) {
                    $record->saveOrFail();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um tipo com este nome.']);
        }
    }
}
