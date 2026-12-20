<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFunction;

/** Text of an HTML fragment (rich text fields): tags removed, entities decoded, spaces collapsed. */
final class PlainText
{
    #[AsTwigFunction('plain_text')]
    public static function of(?string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
