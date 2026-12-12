<?php

declare(strict_types=1);

namespace App\Deploy;

/**
 * The Azure deployment copies the new release over the old one and never deletes anything, so a class removed
 * from git stays on the server and still ends up in the container (outage of 2026-11-25).
 * bin/list-removed-files.sh lists such files at build time; they are deleted before the container is compiled.
 */
final class RemovedFiles
{
    public const LIST = 'config/removed-files.txt';

    /** Code and configuration only: never uploads, storage or the database. */
    private const ALLOWED = '#^(src|modules|templates|translations|migrations|config/(packages|routes))/[\w./ -]+$#';

    /** @return string[] files that could not be deleted */
    public static function delete(string $projectDir): array
    {
        $list = $projectDir . '/' . self::LIST;
        if (!is_file($list)) {
            return [];
        }
        $failed = [];
        foreach (file($list, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [] as $path) {
            $path = trim($path);
            if (str_contains($path, '..') || preg_match(self::ALLOWED, $path) !== 1) {
                continue;
            }
            $file = $projectDir . '/' . $path;
            if (is_file($file) && !@unlink($file) && is_file($file)) {
                $failed[] = $path;
            }
        }

        return $failed;
    }
}
