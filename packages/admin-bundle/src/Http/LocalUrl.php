<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Http;

/**
 * Checks an address received from the browser (?back=…, a hidden "back" input) before redirecting to it: only a path
 * of this site is accepted. Use it in your own controllers wherever a return address comes from the request.
 */
final class LocalUrl
{
    /**
     * $value when it is a path of this site ("/admin/article?page=2"), else null. Refused: other sites, "//host",
     * anything with a backslash (browsers read "/\host" as "//host") or a control character (browsers drop tabs and
     * newlines, so "/<tab>/host" is "//host" too).
     */
    public static function filter(mixed $value): ?string
    {
        return \is_string($value) && preg_match('#^/(?!/)[^\\\\\x00-\x1F\x7F]*$#D', $value) === 1 ? $value : null;
    }
}
