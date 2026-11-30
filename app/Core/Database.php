<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Thin PDO wrapper. Prepared statements only; identifiers are whitelisted by regex.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(array $cfg, bool $withDatabase = true): PDO
    {
        $host = (string)($cfg['host'] ?? 'localhost');
        // On Windows "localhost" first tries IPv6 and costs ~2 s per connection; MySQL on Windows listens on TCP anyway.
        if ($host === 'localhost' && PHP_OS_FAMILY === 'Windows') {
            $host = '127.0.0.1';
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            $host,
            (int)($cfg['port'] ?? 3306),
            $cfg['charset'] ?? 'utf8mb4'
        );
        if ($withDatabase) {
            $dsn .= ';dbname=' . $cfg['database'];
        }
        $pdo = new PDO($dsn, (string)($cfg['username'] ?? ''), (string)($cfg['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $cfg = Config::database();
            if ($cfg === null) {
                throw new RuntimeException('Database is not configured. Create config/database.php.');
            }
            self::$pdo = self::connect($cfg);
        }
        return self::$pdo;
    }

    public static function setPdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function isConnected(): bool
    {
        return self::$pdo !== null;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        // Positional params must be 0..n-1 even if the caller passed an array keyed by ids.
        if ($params && !array_is_list($params) && count(array_filter(array_keys($params), 'is_int')) === count($params)) {
            $params = array_values($params);
        }
        foreach ($params as $key => $value) {
            $name = is_int($key) ? $key + 1 : (str_starts_with((string)$key, ':') ? $key : ':' . $key);
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue($name, is_bool($value) ? (int)$value : $value, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @return array<int, mixed> */
    public static function column(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function ident(string $name): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new RuntimeException('Invalid identifier: ' . $name);
        }
        return '`' . $name . '`';
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_map([self::class, 'ident'], array_keys($data));
        $marks = implode(',', array_fill(0, count($data), '?'));
        self::run('INSERT INTO ' . self::ident($table) . ' (' . implode(',', $cols) . ') VALUES (' . $marks . ')', array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, array $where): int
    {
        if (!$data) {
            return 0;
        }
        $set = [];
        $params = [];
        foreach ($data as $col => $val) {
            $set[] = self::ident($col) . ' = ?';
            $params[] = $val;
        }
        $conds = [];
        foreach ($where as $col => $val) {
            $conds[] = self::ident($col) . ' = ?';
            $params[] = $val;
        }
        return self::run('UPDATE ' . self::ident($table) . ' SET ' . implode(', ', $set) . ' WHERE ' . implode(' AND ', $conds), $params)->rowCount();
    }

    public static function find(string $table, int $id): ?array
    {
        return self::one('SELECT * FROM ' . self::ident($table) . ' WHERE id = ?', [$id]);
    }

    /**
     * Runs $fn inside a transaction. Nested calls join the outer transaction.
     */
    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Builds "IN (?,?,?)" placeholders. Returns "(NULL)" for empty arrays so the query stays valid. */
    public static function in(array $values): string
    {
        return $values ? '(' . implode(',', array_fill(0, count($values), '?')) . ')' : '(NULL)';
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
