<?php
declare(strict_types=1);

namespace App\Core;

final class Logger
{
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function exception(\Throwable $e): void
    {
        self::write('ERROR', get_class($e) . ': ' . self::scrub($e->getMessage()), [
            'file' => $e->getFile() . ':' . $e->getLine(),
            'trace' => self::scrub($e->getTraceAsString()),
        ]);
    }

    /** Removes the configured DB password from any text before it is written. */
    public static function scrub(string $text): string
    {
        try {
            $cfg = Config::database();
            $pw = (string)($cfg['password'] ?? '');
            if ($pw !== '') {
                $text = str_replace($pw, '********', $text);
            }
        } catch (\Throwable) {
        }
        return $text;
    }

    private static function write(string $level, string $message, array $context): void
    {
        $dir = BASE_PATH . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf("[%s] %s %s %s\n", gmdate('Y-m-d H:i:s'), $level, self::scrub($message), $context ? json_encode($context, JSON_UNESCAPED_SLASHES) : '');
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
