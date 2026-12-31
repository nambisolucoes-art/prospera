<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;
use App\Domains\Items\Application\Data\CreateItemData;
use App\Domains\Items\Application\Data\UpdateItemData;
use App\Domains\Items\Domain\ValueObjects\ItemSettings;
use Illuminate\Validation\Validator;

final readonly class ValidateItemInputAction
{
    /** @return array<string,mixed> */
    public function execute(CreateItemData|UpdateItemData $data, AccountingRequirements $requirements): array
    {
        $validator = $data->validator();
        $validator->after(static function (Validator $validator) use ($requirements): void {
            $errors = $validator->errors();
            $accountingErrors = ItemSettings::accountingRequirementErrors($validator->getData(), $requirements);
            foreach ($accountingErrors as $field => $message) {
                if (! $errors->has($field)) {
                    $errors->add($field, $message);
                }
            }
        });

        return $validator->validate();
    }
}
