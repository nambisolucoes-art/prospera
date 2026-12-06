<?php

declare(strict_types=1);

namespace App\Domains\Institucional\Application\Data\Profile\Sections;

use App\Domains\Institucional\Domain\Contracts\SectionValue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Redes sociais: links HTTPS com domínio conferido nas redes do catálogo. */
final readonly class SocialLinksValue implements SectionValue
{
    /** @param list<array{network: string, url: string, name?: string}> $items */
    public function __construct(public array $items) {}

    public static function fromInput(array $input, array $current): static
    {
        $items = array_key_exists('items', $input) ? $input['items'] : ($current['items'] ?? []);
        $networks = config('institutional.social_networks');
        $validated = Validator::validate(['items' => $items ?: []], [
            'items' => ['array', 'max:20'],
            'items.*' => ['array:network,url,name'],
            'items.*.network' => ['required', 'string', 'in:other,'.implode(',', array_keys($networks))],
            'items.*.name' => ['required_if:items.*.network,other', 'string', 'max:80'],
            'items.*.url' => ['required', 'string', 'max:255', 'url:https'],
        ], [
            'items.max' => 'Há mais redes do que o permitido.',
            'items.*.network.in' => 'Escolha uma rede da lista.',
            'items.*.network.required' => 'Escolha uma rede da lista.',
            'items.*.url.url' => 'Informe um link começando com https://.',
            'items.*.url.required' => 'Informe o link da rede.',
            'items.*.url.max' => 'O link deve ter até 255 caracteres.',
        ]);

        $errors = [];

        foreach ($validated['items'] as $index => $item) {
            if ($item['network'] === 'other') {
                continue;
            }

            $host = strtolower((string) parse_url($item['url'], PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;

            $allowed = array_filter(
                $networks[$item['network']]['hosts'],
                fn (string $domain) => $host === $domain || str_ends_with($host, '.'.$domain),
            );

            if ($allowed === []) {
                $errors["value.items.$index.url"] = 'O link deve ser do domínio da rede escolhida.';
            }

        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new self($validated['items']);
    }

    public static function empty(): static
    {
        return new self([]);
    }

    public static function default(): static
    {
        return self::empty();
    }

    public function toArray(): array
    {
        return ['items' => $this->items];
    }
}
