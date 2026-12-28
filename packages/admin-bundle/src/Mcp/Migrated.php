<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * The module between a deployment and its migration: a table or a column is missing.
 *
 * @internal
 */
final class Migrated
{
    /**
     * Answers 503 meanwhile. Not a 401: apps would throw their tokens away and ask to be approved again.
     *
     * @template T
     *
     * @param \Closure(): T $query
     *
     * @return T
     */
    public static function orUnavailable(\Closure $query): mixed
    {
        try {
            return $query();
        } catch (DriverException $e) {
            throw self::isMissing($e) ? new ServiceUnavailableHttpException(300, 'The tables of the MCP module are not up to date: run the pending migrations.', $e) : $e;
        }
    }

    public static function isMissing(DriverException $e): bool
    {
        return $e instanceof TableNotFoundException
            || $e instanceof InvalidFieldNameException
            || str_contains($e->getMessage(), 'no such column'); // SQLite, not converted by DBAL
    }
}
