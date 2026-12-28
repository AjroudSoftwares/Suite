<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

/**
 * Which return addresses an app may declare: https, http on the person's own computer, or the scheme of a known
 * desktop app (cursor://…).
 *
 * @internal
 */
final class RedirectUris
{
    private const int MAX = 10;
    private const array LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @param list<string> $schemes schemes of desktop apps
     *
     * @return list<string>|null null when the list or one of its addresses is refused
     */
    public static function validate(mixed $uris, array $schemes): ?array
    {
        if (!\is_array($uris) || $uris === [] || \count($uris) > self::MAX) {
            return null;
        }
        $valid = [];
        foreach ($uris as $uri) {
            if (!\is_string($uri) || !self::isAllowed($uri, $schemes)) {
                return null;
            }
            $valid[] = $uri;
        }

        return $valid;
    }

    /** Whether the address is on the computer of the person who approves. */
    public static function isLoopback(string $uri): bool
    {
        return str_starts_with($uri, 'http://');
    }

    /** What the consent page says about where the person is sent back: the site, or the app's own scheme. */
    public static function destination(string $uri): string
    {
        $host = (string) parse_url($uri, \PHP_URL_HOST);

        return preg_match('#^https?://#', $uri) === 1 ? $host : parse_url($uri, \PHP_URL_SCHEME) . '://' . $host;
    }

    /** @param list<string> $schemes */
    private static function isAllowed(string $uri, array $schemes): bool
    {
        // Backslashes, spaces and control characters are read differently by browsers and by parse_url().
        if (\strlen($uri) > 2000 || preg_match('/[#\\\\\x00-\x20\x7F]/', $uri) === 1) {
            return false;
        }
        $parts = parse_url($uri);
        if ($parts === false || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme'] ?? '');

        return $scheme === 'https' || \in_array($scheme, $schemes, true) || ($scheme === 'http' && \in_array(strtolower($parts['host']), self::LOOPBACK, true));
    }
}
