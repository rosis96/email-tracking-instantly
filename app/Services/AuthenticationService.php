<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Session;
use App\Core\ValidationException;

final class AuthenticationService
{
    private static ?array $current = null;
    private static bool $loaded = false;

    public static function currentUser(): ?array
    {
        if (self::$loaded) {
            return self::$current;
        }
        self::$loaded = true;
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        $user = self::loadUser((int)$id);
        if (!$user || !(int)$user['is_active']) {
            Session::destroy();
            return null;
        }
        return self::$current = $user;
    }

    public static function loadUser(int $id): ?array
    {
        $u = Database::one(
            'SELECT u.id, u.name, u.email, u.is_active, u.must_change_password, u.last_login_at, r.slug AS role, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$id]
        );
        if (!$u) {
            return null;
        }
        $u['id'] = (int)$u['id'];
        $u['workspace_ids'] = array_map('intval', Database::column('SELECT workspace_id FROM workspace_users WHERE user_id = ?', [$id]));
        $prefs = Database::one('SELECT theme, sidebar_collapsed, default_date_range, table_page_size FROM user_preferences WHERE user_id = ?', [$id]);
        $u['prefs'] = $prefs ?: ['theme' => 'system', 'sidebar_collapsed' => 0, 'default_date_range' => 'this_month', 'table_page_size' => 25];
        return $u;
    }

    public static function setCurrent(?array $user): void
    {
        self::$current = $user;
        self::$loaded = true;
    }

    public static function isLocked(string $identifier, string $ip): bool
    {
        $max = (int)Config::get('app.login.max_attempts', 5);
        $window = (int)Config::get('app.login.window_minutes', 15);
        $failed = (int)Database::value(
            'SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND ip = ? AND succeeded = 0 AND attempted_at > (UTC_TIMESTAMP() - INTERVAL ' . $window . ' MINUTE)',
            [$identifier, $ip]
        );
        return $failed >= $max;
    }

    /**
     * Attempts a login. Returns the user array or throws ValidationException with a friendly message.
     * The 6th attempt within 15 minutes (after 5 failures) is refused even with a correct password.
     */
    public static function attempt(string $email, string $password, string $ip): array
    {
        $identifier = strtolower(trim($email));
        if (self::isLocked($identifier, $ip)) {
            throw new ValidationException(['email' => 'Too many failed attempts. Login is locked for 15 minutes.'], 'Too many failed attempts. Login is locked for 15 minutes.');
        }
        $row = Database::one('SELECT id, password_hash, is_active FROM users WHERE email = ?', [$identifier]);
        $ok = $row && password_verify($password, (string)$row['password_hash']);
        if ($ok && !(int)$row['is_active']) {
            $ok = false;
        }
        Database::insert('login_attempts', [
            'identifier' => $identifier,
            'ip' => $ip,
            'attempted_at' => Database::now(),
            'succeeded' => $ok ? 1 : 0,
        ]);
        if (!$ok) {
            // Same message for unknown email, wrong password and deactivated users.
            throw new ValidationException(['email' => 'The email or password is incorrect.'], 'The email or password is incorrect.');
        }
        if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $row['id']]);
        }
        Database::update('users', ['last_login_at' => Database::now()], ['id' => $row['id']]);
        Session::regenerate();
        Csrf::rotate();
        Session::set('user_id', (int)$row['id']);
        $user = self::loadUser((int)$row['id']);
        self::setCurrent($user);
        return $user;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$current = null;
    }

    public static function validatePassword(string $password, string $confirm): array
    {
        $errors = [];
        $min = (int)Config::get('app.password_min_length', 10);
        if (mb_strlen($password) < $min) {
            $errors['password'] = "Password must be at least $min characters.";
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }
        return $errors;
    }

    public static function pruneAttempts(): void
    {
        Database::run('DELETE FROM login_attempts WHERE attempted_at < (UTC_TIMESTAMP() - INTERVAL 30 DAY)');
    }
}
