<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\PaymentMethods;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\PaymentMethods\UpdatePaymentMethodData;
use App\Domains\Finance\Domain\DTOs\PaymentMethodDTO;
use App\Domains\Finance\Domain\Models\PaymentMethod;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdatePaymentMethodAction
{
    public function execute(UpdatePaymentMethodData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.payment-methods.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new PaymentMethodDTO($data->name, $data->receiptBehavior, $data->paymentBehavior, $data->cardKind);
                $record = PaymentMethod::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
                $record->revise($dto);
                if ($record->isDirty()) {
                    $record->saveOrFail();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma forma com este nome.']);
        }
    }
}
