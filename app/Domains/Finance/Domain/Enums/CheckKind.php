<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Quem emitiu o cheque. */
enum CheckKind: string
{
    case Own = 'own';
    case ThirdParty = 'third_party';

    public function label(): string
    {
        return $this === self::Own ? 'Próprio' : 'De terceiro';
    }

    /** @return list<array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(static fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
