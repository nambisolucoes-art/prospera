<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Parameters;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Parameters\UpdateFinancialParametersData;
use App\Domains\Finance\Domain\Enums\AllocationMode;
use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Finance\Domain\Models\FinancialParameter;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Domains\Items\Domain\ValueObjects\CostCenterAllocation;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateFinancialParametersAction
{
    public function execute(UpdateFinancialParametersData $data, AccessNode $node): void
    {
        Gate::authorize('account.financial-settings.update', $node);

        AuditLog::transaction(function () use ($data, $node): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $records = FinancialParameter::query()->where('account_id', $node->accountId)->lockForUpdate()->get()
                ->keyBy(fn (FinancialParameter $record): string => $record->parameter->value);
            $references = ItemFinancialReference::query()->where('account_id', $node->accountId)
                ->where('analytical', true)->where('active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($data->parameters as $name => $values) {
                $key = FinancialParameterKey::from($name);
                $field = 'parameters.'.$name;
                $record = $records->get($name);

                if ($values['plan_id'] === null) {
                    $record?->delete();

                    continue;
                }

                $plan = $references->get($values['plan_id']);
                if ($plan === null || $plan->kind !== 'plan' || $plan->pass_through
                    || ! in_array($plan->result_classification?->value, $key->classifications(), true)) {
                    throw ValidationException::withMessages([
                        $field.'.plan_id' => 'Selecione uma conta analítica, ativa e com classificação aceita.',
                    ]);
                }

                $mode = $key->acceptsOwnAllocation() ? $values['mode'] : AllocationMode::Inherit;
                $rates = $mode === AllocationMode::Own ? $values['rates'] : [];
                $allocation = CostCenterAllocation::fromPercentages($rates, $field.'.allocation');
                if ($mode === AllocationMode::Own && $allocation->isEmpty()) {
                    throw ValidationException::withMessages([
                        $field.'.allocation' => 'Informe o rateio por centro de custos.',
                    ]);
                }
                foreach (array_keys($allocation->points) as $centerId) {
                    if ($references->get($centerId)?->kind !== 'center') {
                        throw ValidationException::withMessages([
                            $field.'.allocation' => 'Selecione centros de custos analíticos e ativos.',
                        ]);
                    }
                }

                if ($record === null) {
                    $record = FinancialParameter::register($node->accountId, $key, $plan->id, $mode);
                } else {
                    $record->revise($plan->id, $mode);
                }
                if ($record->isDirty()) {
                    $record->saveOrFail();
                }
                $record->syncAllocation($allocation);
            }
        });
    }
}
