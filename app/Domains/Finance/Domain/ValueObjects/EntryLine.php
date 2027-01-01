<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;

/** Parte classificável de um item: o próprio item ou um acréscimo, em um centro de custos ou sem centro. */
final readonly class EntryLine
{
    public const ITEM = 'item';

    /** Ajustes de uma renegociação, separados do item. */
    public const CORRECTION = 'correction';

    public const INTEREST = 'interest';

    public const FINE = 'fine';

    public function __construct(
        public string $type,
        public ?Classification $plan,
        public ?Classification $center,
        public int $basisPoints,
        public Money $net,
        public Money $discount,
    ) {}
}
