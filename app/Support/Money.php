<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Dinheiro em centavos inteiros. No banco é `decimal(14,2)` e no transporte é texto decimal; nunca ponto flutuante.
 */
final readonly class Money
{
    /** Maior valor aceito em uma linha ou total: 999.999.999.999,99. */
    public const MAX_CENTS = 99_999_999_999_999;

    private function __construct(public int $cents) {}

    public static function cents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /** Texto decimal com ponto e até duas casas, como vem do banco ou de um campo já validado. */
    public static function of(string|int|float|null $amount): self
    {
        $decimal = BigDecimal::of((string) ($amount ?? '0'))->toScale(2, RoundingMode::HalfUp);

        return new self($decimal->getUnscaledValue()->toInt());
    }

    /** Quantidade por valor unitário, arredondado uma única vez, com meio para cima. */
    public static function product(string $quantity, string $unitPrice): self
    {
        $decimal = BigDecimal::of($quantity)->multipliedBy($unitPrice)->toScale(2, RoundingMode::HalfUp);
        if ($decimal->isGreaterThan(BigDecimal::ofUnscaledValue(self::MAX_CENTS, 2))) {
            throw new InvalidArgumentException('Valor acima do limite.');
        }

        return new self($decimal->getUnscaledValue()->toInt());
    }

    /** Percentual em pontos-base (1% = 100), arredondado uma única vez. */
    public function percentage(int $basisPoints): self
    {
        $decimal = BigDecimal::of($this->cents)->multipliedBy($basisPoints)
            ->dividedBy(10000, 0, RoundingMode::HalfUp);

        return new self($decimal->toInt());
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function minus(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function negated(): self
    {
        return new self(-$this->cents);
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    /**
     * Distribui pelo maior resto, com empate pela ordem. A soma sempre fecha. Pesos todos zerados dividem por igual.
     *
     * @param  array<array-key, int>  $weights
     * @return array<array-key, self>
     */
    public function allocate(array $weights): array
    {
        if ($weights === []) {
            return [];
        }
        if (min($weights) < 0) {
            throw new InvalidArgumentException('Peso negativo.');
        }

        $total = array_sum($weights);
        if ($total === 0) {
            $weights = array_map(static fn (): int => 1, $weights);
            $total = count($weights);
        }

        $sign = $this->cents < 0 ? -1 : 1;
        $amount = abs($this->cents);
        $shares = [];
        $remainders = [];
        foreach ($weights as $key => $weight) {
            [$quotient, $remainder] = BigDecimal::of($amount)->multipliedBy($weight)->toBigInteger()
                ->quotientAndRemainder($total);
            $shares[$key] = $quotient->toInt();
            $remainders[$key] = $remainder->toInt();
        }

        $missing = $amount - array_sum($shares);
        // arsort é estável: no empate, a primeira linha recebe o centavo.
        arsort($remainders);
        foreach (array_slice(array_keys($remainders), 0, $missing) as $key) {
            $shares[$key]++;
        }

        return array_map(static fn (int $cents): self => new self($sign * $cents), $shares);
    }

    /**
     * Partes iguais, com o centavo extra nas primeiras.
     *
     * @return list<self>
     */
    public function split(int $parts): array
    {
        return array_values($this->allocate(array_fill(0, $parts, 1)));
    }

    /** @param iterable<self> $amounts */
    public static function sum(iterable $amounts): self
    {
        $cents = 0;
        foreach ($amounts as $amount) {
            $cents += $amount->cents;
        }

        return new self($cents);
    }

    public function decimal(): string
    {
        $absolute = abs($this->cents);

        return ($this->cents < 0 ? '-' : '').intdiv($absolute, 100).'.'
            .str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public function formatted(): string
    {
        $absolute = abs($this->cents);

        return ($this->cents < 0 ? '-' : '').'R$ '.number_format(intdiv($absolute, 100), 0, ',', '.')
            .','.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
