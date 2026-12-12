<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\DataTransformerInterface;

/**
 * Visitors type plain text; requests store HTML (the admin shows them as rich text, older ones were written with an
 * editor). Each block of lines becomes an escaped paragraph, single line breaks become <br>.
 *
 * @implements DataTransformerInterface<string, string>
 */
final class PlainTextToHtmlTransformer implements DataTransformerInterface
{
    public function transform(mixed $value): string
    {
        $html = preg_replace(['#<br\s*/?>#i', '#</p>\s*#i'], ["\n", "\n\n"], (string) $value) ?? '';

        return trim(html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5));
    }

    public function reverseTransform(mixed $value): string
    {
        $text = trim(str_replace("\r\n", "\n", (string) $value));
        if ($text === '') {
            return '';
        }
        $paragraphs = preg_split('/\n\s*\n/', $text) ?: [];

        return implode('', array_map(
            static fn (string $paragraph): string => '<p>' . nl2br(htmlspecialchars(trim($paragraph), \ENT_QUOTES | \ENT_HTML5), false) . '</p>',
            $paragraphs,
        ));
    }
}
