<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Exceptions\InvalidFinancialReference;
use App\Domains\Items\Domain\Models\ItemFinancialReference;

final readonly class FindFinancialParentByCodeQuery
{
    public function execute(AccessNode $node, FinancialReferenceKind $kind, ?string $code): ?ItemFinancialReference
    {
        if ($code === null || ($separator = strrpos($code, '.')) === false) {
            return null;
        }

        $prefix = substr($code, 0, $separator);

        return ItemFinancialReference::where('account_id', $node->accountId)->where('kind', $kind->value)
            ->where('code', $prefix)->first()
            ?? throw InvalidFinancialReference::withMessages(['code' => 'Cadastre primeiro o código superior '.$prefix.'.']);
    }
}
