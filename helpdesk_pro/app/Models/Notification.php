<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Notification
{
    public static function add(int $userId, ?int $ticketId, string $type, string $message): void
    {
        $statement = Database::connection()->prepare('INSERT INTO notifications (user_id,ticket_id,type,message) VALUES (?,?,?,?)');
        $statement->execute([$userId,$ticketId,$type,$message]);
    }

    public static function unread(int $userId): array
    {
        $statement = Database::connection()->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 20');
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public static function unreadCount(int $userId): int
    {
        $statement = Database::connection()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
        $statement->execute([$userId]);
        return (int) $statement->fetchColumn();
    }

    public static function markRead(int $id, int $userId): void
    {
        $statement = Database::connection()->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?');
        $statement->execute([$id,$userId]);
    }

    public static function markAllRead(int $userId): void
    {
        $statement = Database::connection()->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?');
        $statement->execute([$userId]);
    }

    public static function notifyUsers(string $role, int $ticketId, string $type, string $message): int
    {
        $pdo = Database::connection();
        $users = $pdo->prepare("SELECT id FROM users WHERE role=? AND is_active=1");
        $users->execute([$role]);
        $count = 0;
        foreach ($users->fetchAll() as $user) {
            $check = $pdo->prepare("SELECT id FROM notifications WHERE user_id=? AND ticket_id=? AND type=?");
            $check->execute([$user['id'],$ticketId,$type]);
            if (!$check->fetch()) {
                self::add((int) $user['id'],$ticketId,$type,$message);
                $count++;
            }
        }
        return $count;
    }

    public static function notifyAllAvailableTechnicians(int $ticketId, string $message): int
    {
        return self::notifyUsers('technician',$ticketId,'ticket_available',$message);
    }
}
