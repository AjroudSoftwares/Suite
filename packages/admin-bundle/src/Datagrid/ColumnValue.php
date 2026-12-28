<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Datagrid;

use Doctrine\DBAL\Types\Types;

/**
 * Whether a text from a request or a file can be compared with a column. If not, PostgreSQL stops with an error, and
 * MySQL finds record 3 for "3 rivers".
 *
 * @internal
 */
final class ColumnValue
{
    private const array LIMITS = [Types::SMALLINT => 32_767, Types::INTEGER => 2_147_483_647, Types::BIGINT => \PHP_INT_MAX];

    /** @param string|null $type Doctrine type of the column */
    public static function fits(string $value, ?string $type): bool
    {
        return match ($type) {
            Types::SMALLINT, Types::INTEGER, Types::BIGINT => filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => -self::LIMITS[$type], 'max_range' => self::LIMITS[$type]]]) !== false,
            Types::DECIMAL, Types::NUMBER, Types::FLOAT, Types::SMALLFLOAT => is_numeric($value),
            Types::GUID => preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $value) === 1,
            default => true,
        };
    }
}
