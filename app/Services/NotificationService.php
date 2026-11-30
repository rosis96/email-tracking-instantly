<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** In-app notifications (header bell). No email is ever sent. */
final class NotificationService
{
    public static function notify(int $userId, string $type, string $title, ?string $body = null, ?string $link = null): int
    {
        return Database::insert('notifications', [
            'user_id' => $userId,
            'type' => $type,
            'title' => mb_substr($title, 0, 255),
            'body' => $body,
            'link' => $link,
        ]);
    }

    public static function unreadCount(int $userId): int
    {
        return (int)Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }

    public static function latest(int $userId, int $limit = 15): array
    {
        return Database::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int)$limit, [$userId]);
    }

    public static function markRead(int $userId, ?int $id = null): void
    {
        if ($id) {
            Database::run('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND read_at IS NULL', [$id, $userId]);
        } else {
            Database::run('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE user_id = ? AND read_at IS NULL', [$userId]);
        }
    }
}
