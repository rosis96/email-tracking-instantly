<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\ValidationException;
use App\Middleware\InstallMiddleware;
use PDO;

final class InstallService
{
    /** @return array<int, array{label:string, pass:bool, hint:string}> */
    public static function environmentChecks(): array
    {
        $storage = BASE_PATH . '/storage';
        $checks = [
            ['label' => 'PHP 8.1 or newer (found ' . PHP_VERSION . ')', 'pass' => PHP_VERSION_ID >= 80100, 'hint' => 'Upgrade PHP to 8.1+ (XAMPP 8.1+, MAMP, or your host control panel).'],
            ['label' => 'pdo_mysql extension', 'pass' => extension_loaded('pdo_mysql'), 'hint' => 'Enable extension=pdo_mysql in php.ini and restart the web server.'],
            ['label' => 'mbstring extension', 'pass' => extension_loaded('mbstring'), 'hint' => 'Enable extension=mbstring in php.ini.'],
            ['label' => 'json extension', 'pass' => function_exists('json_encode'), 'hint' => 'Enable the json extension.'],
            ['label' => 'storage/ is writable', 'pass' => is_dir($storage) && is_writable($storage), 'hint' => 'Make storage/ and its sub-folders writable by the web server user (e.g. chmod -R 775 storage).'],
            ['label' => 'config/ is writable (only needed when config/database.php is missing)', 'pass' => is_file(Config::databasePath()) || is_writable(BASE_PATH . '/config'), 'hint' => 'Create config/database.php by copying config/database.example.php, or make config/ writable.'],
        ];
        return $checks;
    }

    public static function environmentOk(): bool
    {
        foreach (self::environmentChecks() as $c) {
            if (!$c['pass']) {
                return false;
            }
        }
        return true;
    }

    /** Creates config/database.php from the example when missing. Never overwrites. */
    public static function ensureConfig(): bool
    {
        $target = Config::databasePath();
        if (is_file($target)) {
            return false;
        }
        $example = BASE_PATH . '/config/database.example.php';
        if (!@copy($example, $target)) {
            return false;
        }
        @chmod($target, 0640);
        return true;
    }

    /** Connects to the server without a database name. Throws PDOException on failure. */
    public static function connectServer(array $cfg): PDO
    {
        return Database::connect($cfg, false);
    }

    public static function createDatabase(PDO $server, string $name): void
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new ValidationException(['database' => 'The database name may contain only letters, numbers and underscores.']);
        }
        $server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $server->exec("USE `$name`");
    }

    /** Full idempotent setup: database, migrations, seeds. Returns a log of what happened. */
    public static function installDatabase(array $cfg): array
    {
        $log = [];
        $server = self::connectServer($cfg);
        self::createDatabase($server, (string)$cfg['database']);
        $log[] = 'Database `' . $cfg['database'] . '` is ready.';
        Database::setPdo($server);
        $applied = (new MigrationService($server))->migrate();
        $log[] = $applied ? 'Applied migrations: ' . implode(', ', $applied) . '.' : 'No pending migrations.';
        $seeded = self::seed();
        $log[] = "Seeded $seeded missing default rows.";
        return $log;
    }

    /** Inserts roles, settings and lookup options that are missing. Returns rows inserted. */
    public static function seed(): int
    {
        $n = 0;
        foreach (['admin' => 'Administrator', 'campaign_manager' => 'Campaign Manager', 'team_member' => 'Team Member'] as $slug => $name) {
            if (!Database::value('SELECT id FROM roles WHERE slug = ?', [$slug])) {
                Database::insert('roles', ['slug' => $slug, 'name' => $name]);
                $n++;
            }
        }
        $n += SettingsService::seedDefaults();
        $lookups = [
            'infrastructure_provider' => ['Maildoso', 'Google Workspace', 'Microsoft 365', 'Instantly DFY', 'Other'],
            'email_provider' => ['Google Workspace', 'Microsoft 365', 'Maildoso', 'Instantly DFY', 'Other'],
            'lead_source' => ['Apollo', 'LinkedIn Sales Navigator', 'Clay', 'Client list', 'Other'],
            'industry' => ['SaaS', 'Financial services', 'Healthcare', 'Manufacturing', 'Professional services', 'Other'],
        ];
        foreach ($lookups as $group => $values) {
            foreach ($values as $i => $value) {
                if (!Database::value('SELECT id FROM lookup_options WHERE `group` = ? AND value = ?', [$group, $value])) {
                    Database::insert('lookup_options', ['group' => $group, 'value' => $value, 'sort_order' => $i * 10, 'is_active' => 1]);
                    $n++;
                }
            }
        }
        return $n;
    }

    public static function adminExists(): bool
    {
        return (int)Database::value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'admin'") > 0;
    }

    /** Creates the first administrator in a transaction, then writes the lock file. */
    public static function createAdmin(string $name, string $email, string $password, string $confirm): int
    {
        $errors = [];
        $name = trim($name);
        $email = strtolower(trim($email));
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Name is required (max 120 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        $errors += AuthenticationService::validatePassword($password, $confirm);
        if ($errors) {
            throw new ValidationException($errors);
        }
        $id = Database::transaction(function () use ($name, $email, $password) {
            if (Database::value('SELECT id FROM users WHERE email = ?', [$email])) {
                throw new ValidationException(['email' => 'A user with this email already exists.']);
            }
            $roleId = (int)Database::value("SELECT id FROM roles WHERE slug = 'admin'");
            $id = Database::insert('users', [
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role_id' => $roleId,
                'is_active' => 1,
            ]);
            Database::insert('user_preferences', ['user_id' => $id]);
            AuditLogService::$actorId = $id;
            AuditLogService::log('user.create', 'user', $id, null, ['name' => $name, 'email' => $email, 'role' => 'admin'], 'First administrator created by installer');
            return $id;
        });
        self::writeLock();
        return $id;
    }

    public static function writeLock(): void
    {
        $dir = dirname(InstallMiddleware::lockFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        file_put_contents(InstallMiddleware::lockFile(), 'Installed ' . gmdate('c') . "\n");
    }
}
