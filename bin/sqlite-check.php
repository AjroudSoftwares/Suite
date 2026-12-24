<?php

/*
 * Tells whether a SQLite file is damaged: exit 2 for SQLite's own corruption signals (SQLITE_CORRUPT, SQLITE_NOTADB,
 * a failed integrity_check), 0 otherwise. Any other error (locked, missing file, no permission) counts as healthy, so a
 * caller only ever acts on real damage.
 *
 * Used by bin/startup.sh on the public demo, whose data can be rebuilt: a damaged file is set aside and a new demo is
 * installed. Run it as the owner of the file, never as root.
 *   php bin/sqlite-check.php /home/data/db.sqlite
 */

declare(strict_types=1);

const SQLITE_CORRUPT = 11;
const SQLITE_NOTADB = 26;

$path = $argv[1] ?? '';
if ($path === '' || !is_file($path)) {
    exit(0);
}

try {
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]);
    $statement = $pdo->query('PRAGMA integrity_check');
    $result = $statement === false ? 'ok' : (string) $statement->fetchColumn();
    if ($result !== 'ok') {
        fwrite(STDERR, 'integrity_check: ' . $result . "\n");
        exit(2);
    }
} catch (PDOException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(in_array((int) ($e->errorInfo[1] ?? 0), [SQLITE_CORRUPT, SQLITE_NOTADB], true) ? 2 : 0);
}

exit(0);
