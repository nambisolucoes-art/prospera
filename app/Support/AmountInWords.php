<?php

declare(strict_types=1);

namespace App\Support;

/** Valor em reais por extenso: "cento e setenta reais", "mil e dez reais e um centavo". */
final class AmountInWords
{
    private const UNITS = [
        '', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze', 'treze', 'quatorze',
        'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove',
    ];

    private const TENS = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];

    private const HUNDREDS = [
        '', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos', 'seiscentos', 'setecentos', 'oitocentos', 'novecentos',
    ];

    private const SCALES = [1 => ['mil', 'mil'], 2 => ['milhão', 'milhões'], 3 => ['bilhão', 'bilhões'], 4 => ['trilhão', 'trilhões']];

    public static function reais(Money $amount): string
    {
        $cents = abs($amount->cents);
        $whole = intdiv($cents, 100);
        $rest = $cents % 100;
        $parts = [];
        if ($whole > 0 || $rest === 0) {
            // "Um milhão de reais", mas "um milhão e dez reais".
            $of = $whole >= 1_000_000 && $whole % 1_000_000 === 0 ? ' de' : '';
            $parts[] = self::number($whole).$of.($whole === 1 ? ' real' : ' reais');
        }
        if ($rest > 0) {
            $parts[] = self::number($rest).($rest === 1 ? ' centavo' : ' centavos');
        }

        return implode(' e ', $parts);
    }

    private static function number(int $value): string
    {
        if ($value === 0) {
            return 'zero';
        }
        $groups = [];
        for ($scale = 0; $value > 0; $scale++, $value = intdiv($value, 1000)) {
            $group = $value % 1000;
            if ($group > 0) {
                $name = $scale === 0 ? '' : self::SCALES[$scale][$group === 1 ? 0 : 1];
                array_unshift($groups, [$group, $scale === 1 && $group === 1 ? 'mil' : trim(self::group($group).' '.$name)]);
            }
        }
        $text = '';
        foreach ($groups as $index => [$group, $words]) {
            // O "e" só liga o último grupo quando ele é menor que cem ou uma centena redonda.
            $last = $index === count($groups) - 1;
            $text .= ($index === 0 ? '' : ($last && ($group < 100 || $group % 100 === 0) ? ' e ' : ' ')).$words;
        }

        return $text;
    }

    private static function group(int $value): string
    {
        if ($value === 100) {
            return 'cem';
        }
        $rest = $value % 100;
        $words = [self::HUNDREDS[intdiv($value, 100)]];
        if ($rest < 20) {
            $words[] = self::UNITS[$rest];
        } else {
            $words[] = self::TENS[intdiv($rest, 10)];
            $words[] = self::UNITS[$rest % 10];
        }

        return implode(' e ', array_filter($words, static fn (string $word): bool => $word !== ''));
    }
}
