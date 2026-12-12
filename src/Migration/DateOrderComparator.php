<?php

declare(strict_types=1);

namespace App\Migration;

use Doctrine\Migrations\Version\Comparator;
use Doctrine\Migrations\Version\Version;

/**
 * Runs migrations in date order (the VersionYYYYMMDDhhmmss part), whatever their namespace. Doctrine's default sorts
 * by full class name, which would run every module migration (AjroudSuite\…) before every core one (DoctrineMigrations\…).
 */
final class DateOrderComparator implements Comparator
{
    public function compare(Version $a, Version $b): int
    {
        return [self::date($a), (string) $a] <=> [self::date($b), (string) $b];
    }

    private static function date(Version $version): string
    {
        return preg_match('/Version(\d{14})$/', (string) $version, $m) === 1 ? $m[1] : (string) $version;
    }
}
