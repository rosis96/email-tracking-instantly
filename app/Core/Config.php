<?php
declare(strict_types=1);

namespace App\Core;

final class Config
{
    private static array $items = [];

    public static function load(): void
    {
        self::$items['app'] = require BASE_PATH . '/config/app.php';
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $part) {
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }

    public static function databasePath(): string
    {
        return BASE_PATH . '/config/database.php';
    }

    /** Database configuration, or null when config/database.php does not exist yet. */
    public static function database(): ?array
    {
        if (isset(self::$items['database_override'])) {
            return self::$items['database_override'];
        }
        $file = self::databasePath();
        if (!is_file($file)) {
            return null;
        }
        $cfg = require $file;
        return is_array($cfg) ? $cfg : null;
    }

    public static function overrideDatabase(?array $cfg): void
    {
        if ($cfg === null) {
            unset(self::$items['database_override']);
        } else {
            self::$items['database_override'] = $cfg;
        }
    }
}
