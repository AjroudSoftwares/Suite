<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

/**
 * Time-based codes, as authenticator apps compute them: RFC 6238 with SHA-1, 6 digits, 30 seconds.
 *
 * @internal
 */
final class Totp
{
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const int PERIOD = 30;

    /** 160 bits, in base 32. */
    public static function secret(): string
    {
        $secret = '';
        for ($i = 0; $i < 32; ++$i) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }

        return $secret;
    }

    public static function step(int $time): int
    {
        return intdiv($time, self::PERIOD);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = \ord($hash[19]) & 0x0F;
        $number = ((\ord($hash[$offset]) & 0x7F) << 24) | (\ord($hash[$offset + 1]) << 16) | (\ord($hash[$offset + 2]) << 8) | \ord($hash[$offset + 3]);

        return str_pad((string) ($number % 1_000_000), 6, '0', \STR_PAD_LEFT);
    }

    /** The step this code belongs to, one before or after now included (clocks differ); null when it is wrong. */
    public static function match(string $secret, string $code, int $time): ?int
    {
        $found = null;
        foreach ([-1, 0, 1] as $drift) {
            if (hash_equals(self::code($secret, self::step($time) + $drift), $code)) {
                $found = self::step($time) + $drift;
            }
        }

        return $found;
    }

    /** The address authenticator apps read from the QR code. */
    public static function uri(string $secret, string $issuer, string $user): string
    {
        return \sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%s', rawurlencode($issuer), rawurlencode($user), $secret, rawurlencode($issuer));
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', \STR_PAD_LEFT);
        }

        return implode('', array_map(static fn (string $byte): string => \chr((int) bindec($byte) & 0xFF), array_filter(str_split($bits, 8), static fn (string $byte): bool => \strlen($byte) === 8)));
    }
}
