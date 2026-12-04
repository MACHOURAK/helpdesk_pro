<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Notification
{
    public static function add(int $userId, ?int $ticketId, string $type, string $message, ?int $approvalRequestId = null): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO notifications (user_id,ticket_id,approval_request_id,type,message) VALUES (?,?,?,?,?)'
        );
        $statement->execute([$userId,$ticketId,$approvalRequestId,$type,$message]);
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

    public static function employeeResolutionNotifications(int $userId, int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));
        $statement = Database::connection()->prepare(
            "SELECT n.id,n.ticket_id,n.type,n.message,n.is_read,n.created_at
             FROM notifications n
             JOIN tickets t ON t.id=n.ticket_id
             WHERE n.user_id=? AND n.type='ticket_resolved' AND t.user_id=?
             ORDER BY n.created_at DESC,n.id DESC
             LIMIT $limit"
        );
        $statement->execute([$userId, $userId]);
        return $statement->fetchAll();
    }

    public static function employeeResolutionUnreadCount(int $userId): int
    {
        $statement = Database::connection()->prepare(
            "SELECT COUNT(*)
             FROM notifications n
             JOIN tickets t ON t.id=n.ticket_id
             WHERE n.user_id=? AND n.type='ticket_resolved' AND n.is_read=0 AND t.user_id=?"
        );
        $statement->execute([$userId, $userId]);
        return (int) $statement->fetchColumn();
    }

    public static function markEmployeeResolutionRead(int $id, int $userId): void
    {
        $statement = Database::connection()->prepare(
            "UPDATE notifications n
             JOIN tickets t ON t.id=n.ticket_id
             SET n.is_read=1
             WHERE n.id=? AND n.user_id=? AND n.type='ticket_resolved' AND t.user_id=?"
        );
        $statement->execute([$id, $userId, $userId]);
    }

    public static function markAllEmployeeResolutionRead(int $userId): void
    {
        $statement = Database::connection()->prepare(
            "UPDATE notifications n
             JOIN tickets t ON t.id=n.ticket_id
             SET n.is_read=1
             WHERE n.user_id=? AND n.type='ticket_resolved' AND t.user_id=?"
        );
        $statement->execute([$userId, $userId]);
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

    public static function markTicketAvailableRead(int $ticketId, int $userId): void
    {
        $statement = Database::connection()->prepare(
            "UPDATE notifications SET is_read=1
             WHERE ticket_id=? AND user_id=? AND type='ticket_available'"
        );
        $statement->execute([$ticketId, $userId]);
    }

    public static function markPrivateMessagesRead(int $userId): void
    {
        $statement = Database::connection()->prepare(
            "UPDATE notifications SET is_read=1
             WHERE user_id=? AND type='private_message' AND is_read=0"
        );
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
