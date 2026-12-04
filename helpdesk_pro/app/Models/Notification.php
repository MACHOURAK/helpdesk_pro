<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Notification
{
    private const EMPLOYEE_TICKET_TYPES = "'ticket_resolved','ticket_status','ticket_reopened','ticket_priority','assignment','ticket_transfer','approval_ticket_created'";
    private const EMPLOYEE_APPROVAL_TYPES = "'approval_approved','approval_rejected'";

    public static function add(int $userId, ?int $ticketId, string $type, string $message, ?int $approvalRequestId = null): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO notifications (user_id,ticket_id,approval_request_id,type,message) VALUES (?,?,?,?,?)'
        );
        $statement->execute([$userId,$ticketId,$approvalRequestId,$type,$message]);
    }

    public static function forUser(int $userId, int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min($perPage, 100));
        $offset = (max(1, $page) - 1) * $perPage;
        $statement = Database::connection()->prepare(
            'SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT '
            . $perPage . ' OFFSET ' . $offset
        );
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public static function unread(int $userId, int $page = 1): array
    {
        return self::forUser($userId, $page);
    }

    public static function countForUser(int $userId): int
    {
        $statement = Database::connection()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=?');
        $statement->execute([$userId]);
        return (int) $statement->fetchColumn();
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

    public static function forEmployee(int $userId, int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min($perPage, 100));
        $offset = (max(1, $page) - 1) * $perPage;
        $statement = Database::connection()->prepare(
            'SELECT n.*
             FROM notifications n
             WHERE n.user_id=?
               AND ' . self::employeeVisibilityCondition() . '
             ORDER BY n.created_at DESC,n.id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $statement->execute([$userId, $userId, $userId]);
        return $statement->fetchAll();
    }

    public static function employeeCount(int $userId): int
    {
        $statement = Database::connection()->prepare(
            'SELECT COUNT(*)
             FROM notifications n
             WHERE n.user_id=?
               AND ' . self::employeeVisibilityCondition()
        );
        $statement->execute([$userId, $userId, $userId]);
        return (int) $statement->fetchColumn();
    }

    public static function employeeUnreadCount(int $userId): int
    {
        $statement = Database::connection()->prepare(
            'SELECT COUNT(*)
             FROM notifications n
             WHERE n.user_id=? AND n.is_read=0
               AND ' . self::employeeVisibilityCondition()
        );
        $statement->execute([$userId, $userId, $userId]);
        return (int) $statement->fetchColumn();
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

    public static function markEmployeeRead(int $id, int $userId): void
    {
        $statement = Database::connection()->prepare(
            'UPDATE notifications n
             SET n.is_read=1
             WHERE n.id=? AND n.user_id=?
               AND ' . self::employeeVisibilityCondition()
        );
        $statement->execute([$id, $userId, $userId, $userId]);
    }

    public static function markAllEmployeeRead(int $userId): void
    {
        $statement = Database::connection()->prepare(
            'UPDATE notifications n
             SET n.is_read=1
             WHERE n.user_id=?
               AND ' . self::employeeVisibilityCondition()
        );
        $statement->execute([$userId, $userId, $userId]);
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

    public static function markTicketAvailableReadForTechnicians(int $ticketId): void
    {
        $statement = Database::connection()->prepare(
            "UPDATE notifications n
             JOIN users u ON u.id=n.user_id AND u.role='technician'
             SET n.is_read=1
             WHERE n.ticket_id=? AND n.type='ticket_available' AND n.is_read=0"
        );
        $statement->execute([$ticketId]);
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

    public static function notifyAllAvailableTechnicians(
        int $ticketId,
        string $message,
        bool $allowRepeat = false
    ): int
    {
        if (!$allowRepeat) {
            return self::notifyUsers('technician',$ticketId,'ticket_available',$message);
        }

        $users = Database::connection()->query(
            "SELECT id FROM users WHERE role='technician' AND is_active=1"
        );
        $count = 0;
        foreach ($users->fetchAll() as $user) {
            self::add((int) $user['id'], $ticketId, 'ticket_available', $message);
            $count++;
        }
        return $count;
    }

    public static function notifyTicketChange(
        int $ticketId,
        string $type,
        string $message,
        int $actorId
    ): void {
        $pdo = Database::connection();
        $ticket = $pdo->prepare(
            'SELECT t.user_id,t.technician_id,employee.is_active employee_active,
                    technician.is_active technician_active
             FROM tickets t
             JOIN users employee ON employee.id=t.user_id
             LEFT JOIN users technician ON technician.id=t.technician_id
             WHERE t.id=? AND t.deleted_at IS NULL'
        );
        $ticket->execute([$ticketId]);
        $row = $ticket->fetch();
        if (!$row) {
            return;
        }

        $recipients = [];
        if ((bool) $row['employee_active'] && (int) $row['user_id'] !== $actorId) {
            $recipients[(int) $row['user_id']] = true;
        }
        if (
            $row['technician_id'] !== null
            && (bool) $row['technician_active']
            && (int) $row['technician_id'] !== $actorId
        ) {
            $recipients[(int) $row['technician_id']] = true;
        }
        $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1");
        foreach ($admins->fetchAll() as $admin) {
            if ((int) $admin['id'] !== $actorId) {
                $recipients[(int) $admin['id']] = true;
            }
        }

        foreach (array_keys($recipients) as $recipientId) {
            self::add($recipientId, $ticketId, $type, $message);
        }
    }

    private static function employeeVisibilityCondition(): string
    {
        return "(
            (n.type IN (" . self::EMPLOYEE_TICKET_TYPES . ")
             AND n.ticket_id IS NOT NULL
             AND EXISTS (
                SELECT 1 FROM tickets owned_ticket
                WHERE owned_ticket.id=n.ticket_id
                  AND owned_ticket.user_id=?
                  AND owned_ticket.deleted_at IS NULL
             ))
            OR
            (n.type IN (" . self::EMPLOYEE_APPROVAL_TYPES . ")
             AND n.approval_request_id IS NOT NULL
             AND EXISTS (
                SELECT 1 FROM approval_requests owned_request
                WHERE owned_request.id=n.approval_request_id
                  AND owned_request.requester_id=?
             ))
        )";
    }
}
