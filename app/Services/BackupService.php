<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * Database backups to storage/backups. Uses mysqldump when available (credentials passed through a temporary
 * 0600 option file that is deleted afterwards); otherwise a PDO-based SQL export. Never echoes credentials.
 * The app never restores automatically — see README for manual restore steps.
 */
final class BackupService
{
    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/backups';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d;
    }

    public static function list(): array
    {
        $files = glob(self::dir() . '/revcadence_*.sql') ?: [];
        rsort($files);
        return array_map(static fn($f) => ['name' => basename($f), 'size' => filesize($f), 'modified' => gmdate('Y-m-d H:i:s', (int)filemtime($f))], $files);
    }

    public static function pathFor(string $name): ?string
    {
        if (!preg_match('/^revcadence_\d{8}_\d{6}\.sql$/', $name)) {
            return null;
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Creates a backup. Returns ['file' => name, 'method' => mysqldump|pdo, 'bytes' => int]. */
    public static function create(?int $userId = null): array
    {
        $cfg = Config::database();
        if (!$cfg) {
            throw new \RuntimeException('Database is not configured.');
        }
        $name = 'revcadence_' . gmdate('Ymd_His') . '.sql';
        $path = self::dir() . '/' . $name;
        $method = 'pdo';
        $dump = self::findMysqldump();
        if ($dump !== null && function_exists('proc_open')) {
            $opt = tempnam(sys_get_temp_dir(), 'rcos');
            @chmod($opt, 0600);
            file_put_contents($opt, "[client]\nuser=\"" . addslashes((string)$cfg['username']) . "\"\npassword=\"" . addslashes((string)$cfg['password']) . "\"\nhost=\"" . addslashes((string)$cfg['host']) . "\"\nport=" . (int)$cfg['port'] . "\n");
            $cmd = [$dump, '--defaults-extra-file=' . $opt, '--single-transaction', '--routines', '--default-character-set=utf8mb4', '--result-file=' . $path, (string)$cfg['database']];
            $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $ok = false;
            if (is_resource($proc)) {
                stream_get_contents($pipes[1]);
                $err = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $ok = proc_close($proc) === 0 && is_file($path) && filesize($path) > 0;
                if (!$ok && $err) {
                    \App\Core\Logger::error('mysqldump failed, falling back to PDO export', ['error' => \App\Core\Logger::scrub((string)$err)]);
                }
            }
            @unlink($opt);
            if ($ok) {
                $method = 'mysqldump';
            }
        }
        if ($method === 'pdo') {
            self::pdoExport($path);
        }
        AuditLogService::$actorId = $userId ?? AuditLogService::$actorId;
        AuditLogService::log('database.backup_export', 'database', null, null, ['file' => $name, 'method' => $method]);
        return ['file' => $name, 'method' => $method, 'bytes' => (int)filesize($path)];
    }

    public static function findMysqldump(): ?string
    {
        $candidates = ['mysqldump', 'C:\\xampp\\mysql\\bin\\mysqldump.exe', '/Applications/MAMP/Library/bin/mysqldump', '/usr/bin/mysqldump', '/usr/local/bin/mysqldump', '/opt/homebrew/bin/mysqldump'];
        foreach ($candidates as $c) {
            if (str_contains($c, '/') || str_contains($c, '\\')) {
                if (is_file($c) && is_executable($c)) {
                    return $c;
                }
                continue;
            }
            $which = stripos(PHP_OS, 'WIN') === 0 ? @shell_exec('where ' . $c . ' 2>NUL') : @shell_exec('command -v ' . $c . ' 2>/dev/null');
            $line = trim(strtok((string)$which, "\r\n") ?: '');
            if ($line !== '' && is_file($line)) {
                return $line;
            }
        }
        return null;
    }

    public static function pdoExport(string $path): void
    {
        $pdo = Database::pdo();
        $fh = fopen($path, 'w');
        fwrite($fh, "-- RevCadence Campaign OS backup (PDO export) " . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(\PDO::FETCH_NUM)[1];
            fwrite($fh, "DROP TABLE IF EXISTS `$t`;\n$create;\n\n");
            // Generated columns cannot be inserted.
            $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . " AND (EXTRA NOT LIKE '%GENERATED%' AND EXTRA NOT LIKE '%PERSISTENT%' AND EXTRA NOT LIKE '%STORED%' AND EXTRA NOT LIKE '%VIRTUAL%') ORDER BY ORDINAL_POSITION")->fetchAll(\PDO::FETCH_COLUMN);
            $colList = '`' . implode('`,`', $cols) . '`';
            $stmt = $pdo->query("SELECT $colList FROM `$t`");
            $batch = [];
            while ($row = $stmt->fetch(\PDO::FETCH_NUM)) {
                $batch[] = '(' . implode(',', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
                if (count($batch) >= 200) {
                    fwrite($fh, "INSERT INTO `$t` ($colList) VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                fwrite($fh, "INSERT INTO `$t` ($colList) VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
    }
}
