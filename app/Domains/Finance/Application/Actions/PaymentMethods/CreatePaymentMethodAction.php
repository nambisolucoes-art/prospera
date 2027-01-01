<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\PaymentMethods;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\PaymentMethods\CreatePaymentMethodData;
use App\Domains\Finance\Domain\DTOs\PaymentMethodDTO;
use App\Domains\Finance\Domain\Models\PaymentMethod;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreatePaymentMethodAction
{
    public function execute(CreatePaymentMethodData $data, AccessNode $node): PaymentMethod
    {
        Gate::authorize('account.payment-methods.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): PaymentMethod {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new PaymentMethodDTO($data->name, $data->receiptBehavior, $data->paymentBehavior, $data->cardKind);
                $record = PaymentMethod::register($dto, $node->accountId);
                $record->saveOrFail();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma forma com este nome.']);
        }
    }
}
