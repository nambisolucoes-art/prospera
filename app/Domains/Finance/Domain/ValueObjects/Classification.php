<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

/** Plano de contas ou centro de custos com o retrato da época. */
final readonly class Classification
{
    public function __construct(public int $id, public string $code, public string $name) {}

    /** @return array<string,int|string|null> */
    public static function columns(?self $classification, string $prefix): array
    {
        return [
            $prefix.'_id' => $classification?->id, $prefix.'_code' => $classification?->code,
            $prefix.'_name' => $classification?->name,
        ];
    }
}
