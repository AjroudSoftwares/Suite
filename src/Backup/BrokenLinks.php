<?php

declare(strict_types=1);

namespace App\Backup;

use Doctrine\DBAL\Connection;
use PDO;

/**
 * Records pointing to a record that no longer exists (an invoice whose client was deleted…). They date from
 * before ForeignKeysMiddleware (SQLite did not enforce foreign keys), or from another tool. app:sqlite and
 * Paramètres → Sauvegardes show them; only app:sqlite --repair-links changes anything.
 *
 * @phpstan-type BrokenLink array{table: string, column: string, parent: string, count: int}
 */
final readonly class BrokenLinks
{
    public function __construct(private Connection $connection)
    {
    }

    /** @return list<BrokenLink> one entry per column with broken links, most first; empty on another driver */
    public function find(): array
    {
        $pdo = $this->connection->getNativeConnection();
        if (!$pdo instanceof PDO || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'table' => (string) $row['table_name'],
            'column' => (string) $row['column_name'],
            'parent' => (string) $row['parent_name'],
            'count' => (int) $row['broken'],
        ], $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT c."table" AS table_name, k."from" AS column_name, c.parent AS parent_name, COUNT(*) AS broken
            FROM pragma_foreign_key_check AS c
            JOIN pragma_foreign_key_list(c."table") AS k ON k.id = c.fkid AND k.seq = 0
            GROUP BY c."table", k."from", c.parent
            ORDER BY broken DESC, table_name, column_name
            SQL));
    }

    /**
     * Does what the database would have done when the target was deleted: CASCADE deletes the record, otherwise the link
     * is emptied. A row of a linking table (nothing but links) is deleted. A link that is required, with no such rule,
     * is left for a person to decide. All or nothing; back up first.
     *
     * @return array{emptied: int, deleted: int, left: int}
     */
    public function repair(): array
    {
        return $this->connection->transactional(function (Connection $connection): array {
            $done = ['emptied' => 0, 'deleted' => 0];
            // A deleted record can leave its own children behind: look again until nothing changes.
            do {
                $changed = 0;
                foreach ($this->find() as $link) {
                    $action = $this->action($link['table'], $link['column']);
                    if ($action === null) {
                        continue;
                    }
                    $table = $connection->quoteSingleIdentifier($link['table']);
                    $column = $connection->quoteSingleIdentifier($link['column']);
                    $broken = 'rowid IN (SELECT c.rowid FROM pragma_foreign_key_check(:table) AS c JOIN pragma_foreign_key_list(:table) AS k ON k.id = c.fkid AND k.seq = 0 WHERE k."from" = :column)';
                    $count = (int) $connection->executeStatement(
                        $action === 'deleted' ? "DELETE FROM $table WHERE $broken" : "UPDATE $table SET $column = NULL WHERE $broken",
                        ['table' => $link['table'], 'column' => $link['column']],
                    );
                    $done[$action] += $count;
                    $changed += $count;
                }
            } while ($changed > 0);

            return $done + ['left' => array_sum(array_column($this->find(), 'count'))];
        });
    }

    /** @return 'emptied'|'deleted'|null null: a person decides */
    private function action(string $table, string $column): ?string
    {
        $links = $this->connection->fetchAllKeyValue('SELECT "from", on_delete FROM pragma_foreign_key_list(?)', [$table]);
        $required = $this->connection->fetchAllKeyValue('SELECT name, "notnull" OR pk > 0 FROM pragma_table_info(?)', [$table]);

        return match (true) {
            $links[$column] === 'CASCADE', array_diff_key($required, $links) === [] => 'deleted',
            !$required[$column] => 'emptied',
            default => null,
        };
    }
}
