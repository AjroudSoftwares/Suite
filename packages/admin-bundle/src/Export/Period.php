<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Export;

/**
 * Named periods of an export ("last month", "this quarter"…) as date bounds, start included and end excluded.
 *
 * @internal
 */
final class Period
{
    public const array RANGES = ['all', 'today', 'this_week', 'last_7_days', 'this_month', 'last_month', 'last_30_days', 'this_quarter', 'last_quarter', 'this_year', 'last_year', 'custom'];

    /** @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable} from (included), to (excluded) */
    public static function bounds(string $range, ?string $from = null, ?string $to = null, \DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        $today = $now->setTime(0, 0);
        $month = $today->modify('first day of this month');
        $quarter = $today->setDate((int) $today->format('Y'), intdiv((int) $today->format('n') - 1, 3) * 3 + 1, 1);
        $year = $today->setDate((int) $today->format('Y'), 1, 1);

        return match ($range) {
            'today' => [$today, $today->modify('+1 day')],
            'this_week' => [$today->modify('monday this week'), $today->modify('monday next week')],
            'last_7_days' => [$today->modify('-6 days'), $today->modify('+1 day')],
            'this_month' => [$month, $month->modify('+1 month')],
            'last_month' => [$month->modify('-1 month'), $month],
            'last_30_days' => [$today->modify('-29 days'), $today->modify('+1 day')],
            'this_quarter' => [$quarter, $quarter->modify('+3 months')],
            'last_quarter' => [$quarter->modify('-3 months'), $quarter],
            'this_year' => [$year, $year->modify('+1 year')],
            'last_year' => [$year->modify('-1 year'), $year],
            'custom' => [self::date($from), self::date($to)?->modify('+1 day')],
            default => [null, null],
        };
    }

    private static function date(?string $value): ?\DateTimeImmutable
    {
        $date = $value !== null ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return $date !== false ? $date : null;
    }
}
