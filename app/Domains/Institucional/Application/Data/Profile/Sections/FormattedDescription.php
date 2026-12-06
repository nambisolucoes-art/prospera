<?php

declare(strict_types=1);

namespace App\Domains\Institucional\Application\Data\Profile\Sections;

use Dom\HTMLDocument;
use Dom\Node;
use Illuminate\Support\Facades\Validator;

final readonly class FormattedDescription
{
    private const ELEMENTS = ['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li'];

    public static function clean(mixed $input): ?string
    {
        Validator::validate(['description_html' => $input], ['description_html' => ['nullable', 'string', 'max:20000']]);

        if (! is_string($input) || trim($input) === '') {
            return null;
        }

        $document = HTMLDocument::createFromString($input, LIBXML_NOERROR, 'UTF-8');
        $body = $document->querySelector('body');

        return $body === null ? null : self::content($body);
    }

    private static function content(Node $parent): string
    {
        $html = '';

        foreach ($parent->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $html .= htmlspecialchars($node->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                continue;
            }

            if ($node->nodeType !== XML_ELEMENT_NODE || in_array($node->nodeName, ['script', 'style'], true)) {
                continue;
            }

            $tag = strtolower($node->nodeName);
            $content = self::content($node);
            if ($tag === 'br') {
                $html .= '<br>';
            } elseif (in_array($tag, self::ELEMENTS, true)) {
                $html .= "<$tag>$content</$tag>";
            } else {
                $html .= $content;
            }
        }

        return $html;
    }
}
