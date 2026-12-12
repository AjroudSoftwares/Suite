<?php

declare(strict_types=1);

namespace App\Service\Contact;

/**
 * Where a visitor came from, as app.js records it in sessionStorage on their first page (UTM parameters, the
 * referring site, the landing page) and sends with the contact form. Untrusted input: known keys only, short
 * plain strings.
 */
final class Attribution
{
    private const array KEYS = ['source', 'medium', 'campaign', 'referrer', 'landing'];

    private const int MAX_LENGTH = 200;

    /** @return array<string, string>|null */
    public static function parse(?string $json): ?array
    {
        if ($json === null || $json === '' || \strlen($json) > 4000) {
            return null;
        }
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!\is_array($data)) {
            return null;
        }
        $clean = [];
        foreach (self::KEYS as $key) {
            $value = $data[$key] ?? null;
            if (\is_string($value) && ($value = trim(strip_tags($value))) !== '') {
                $clean[$key] = mb_substr($value, 0, self::MAX_LENGTH);
            }
        }

        return $clean ?: null;
    }
}
