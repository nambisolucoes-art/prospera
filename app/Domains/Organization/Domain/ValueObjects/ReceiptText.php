<?php

declare(strict_types=1);

namespace App\Domains\Organization\Domain\ValueObjects;

/** Texto do recibo, com os dados do recebimento entre chaves. */
final readonly class ReceiptText
{
    public const DEFAULT = 'Declaramos que na data de {data} recebemos de {contraparte} ({documento}) a importância de {valor_extenso} ({valor}) '
        .'referente ao pagamento dos títulos discriminados abaixo:';

    public const VARIABLES = ['data', 'contraparte', 'documento', 'valor', 'valor_extenso'];

    /** Sem estes, o recibo não diz de quem nem quanto foi recebido. */
    public const REQUIRED = ['contraparte', 'valor'];

    /** O que impede gravar o texto, ou nulo. */
    public static function problem(string $text): ?string
    {
        preg_match_all('/\{([^{}]*)\}/', $text, $found);
        $unknown = array_diff($found[1], self::VARIABLES);
        if ($unknown !== []) {
            return 'O campo {'.reset($unknown).'} não existe. Use os campos da lista.';
        }
        $missing = array_diff(self::REQUIRED, $found[1]);

        return $missing === [] ? null : 'O texto precisa ter {'.implode('} e {', $missing).'}.';
    }

    /** @param array<string,string> $values */
    public static function fill(string $text, array $values): string
    {
        if (($values['documento'] ?? '') === '') {
            // Contraparte sem documento não deixa parênteses vazios.
            $text = str_replace([' ({documento})', '({documento})'], '', $text);
        }

        return strtr($text, array_combine(array_map(static fn (string $key): string => '{'.$key.'}', array_keys($values)), $values));
    }
}
