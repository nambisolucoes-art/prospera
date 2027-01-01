<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\AccountTypes;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\AccountTypes\CreateFinancialAccountTypeData;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateFinancialAccountTypeAction
{
    public function execute(CreateFinancialAccountTypeData $data, AccessNode $node): FinancialAccountType
    {
        Gate::authorize('account.financial-account-types.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): FinancialAccountType {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new FinancialAccountTypeDTO($data->name, $data->nature, $data->requiresBranch, $data->requiresNumber);
                $record = FinancialAccountType::register($dto, $node->accountId);
                $record->saveOrFail();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um tipo com este nome.']);
        }
    }
}
