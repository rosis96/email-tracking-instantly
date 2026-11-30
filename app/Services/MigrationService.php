<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Runs database/migrations/*.php in filename order, recording each in schema_migrations.
 * A migration file returns either a list of SQL statements or a callable(PDO, MigrationService).
 * Migrations never drop, truncate or overwrite data.
 */
final class MigrationService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function ensureMigrationsTable(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(190) NOT NULL,
            applied_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_schema_migrations (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** @return string[] migration names (file basenames without .php) */
    public function all(): array
    {
        $files = glob(BASE_PATH . '/database/migrations/*.php') ?: [];
        sort($files, SORT_STRING);
        return array_map(static fn($f) => basename($f, '.php'), $files);
    }

    /** @return string[] */
    public function applied(): array
    {
        $this->ensureMigrationsTable();
        return $this->pdo->query('SELECT migration FROM schema_migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return string[] */
    public function pending(): array
    {
        return array_values(array_diff($this->all(), $this->applied()));
    }

    /** Runs pending migrations. Returns the names applied. */
    public function migrate(?callable $log = null): array
    {
        $done = [];
        foreach ($this->pending() as $name) {
            $definition = (static function (string $__f) {
                return require $__f;
            })(BASE_PATH . '/database/migrations/' . $name . '.php');
            if (is_callable($definition)) {
                $definition($this->pdo, $this);
            } elseif (is_array($definition)) {
                foreach ($definition as $sql) {
                    if (is_callable($sql)) {
                        $sql($this->pdo, $this);
                    } else {
                        $this->pdo->exec($sql);
                    }
                }
            }
            $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (migration, applied_at) VALUES (?, UTC_TIMESTAMP())');
            $stmt->execute([$name]);
            $done[] = $name;
            if ($log) {
                $log($name);
            }
        }
        return $done;
    }

    public function tableExists(string $table): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $s->execute([$table]);
        return (int)$s->fetchColumn() > 0;
    }

    public function columnExists(string $table, string $column): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $s->execute([$table, $column]);
        return (int)$s->fetchColumn() > 0;
    }

    public function indexExists(string $table, string $index): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $s->execute([$table, $index]);
        return (int)$s->fetchColumn() > 0;
    }

    /** Adds a column only when it is missing (for future migrations). */
    public function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        if (!$this->columnExists($table, $column)) {
            $this->pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }

    /** Writes database/schema.sql from the live schema (reference copy). */
    public function dumpSchema(string $path): int
    {
        $tables = $this->pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
        $order = $this->dependencyOrder($tables);
        $out = "-- RevCadence Campaign OS — reference schema generated from migrations on " . gmdate('Y-m-d H:i:s') . " UTC\n"
            . "-- Do not import this over a live database; run php scripts/migrate.php instead.\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($order as $t) {
            $row = $this->pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
            $sql = preg_replace('/ AUTO_INCREMENT=\d+/', '', (string)$row[1]);
            $sql = preg_replace('/^CREATE TABLE/', 'CREATE TABLE IF NOT EXISTS', $sql);
            $out .= $sql . ";\n\n";
        }
        $out .= "SET FOREIGN_KEY_CHECKS=1;\n";
        file_put_contents($path, $out);
        return count($order);
    }

    /** @param string[] $tables */
    private function dependencyOrder(array $tables): array
    {
        $deps = array_fill_keys($tables, []);
        $rows = $this->pdo->query("SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll();
        foreach ($rows as $r) {
            if ($r['TABLE_NAME'] !== $r['REFERENCED_TABLE_NAME'] && isset($deps[$r['TABLE_NAME']])) {
                $deps[$r['TABLE_NAME']][] = $r['REFERENCED_TABLE_NAME'];
            }
        }
        $sorted = [];
        $visit = function (string $t, array $stack = []) use (&$visit, &$sorted, $deps): void {
            if (in_array($t, $sorted, true) || in_array($t, $stack, true)) {
                return;
            }
            foreach ($deps[$t] ?? [] as $d) {
                $visit($d, [...$stack, $t]);
            }
            $sorted[] = $t;
        };
        foreach ($tables as $t) {
            $visit($t);
        }
        return $sorted;
    }
}
