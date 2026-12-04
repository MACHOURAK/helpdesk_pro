<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class TechnicianMessage
{
    public static function isInstalled(): bool
    {
        $statement = Database::connection()->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema=DATABASE() AND table_name='technician_messages'"
        );
        return (int) $statement->fetchColumn() === 1;
    }

    public static function conversations(int $technicianId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT peer.id peer_id,peer.name peer_name,
                    (SELECT latest.body
                     FROM technician_messages latest
                     WHERE (latest.sender_id=? AND latest.recipient_id=peer.id)
                        OR (latest.sender_id=peer.id AND latest.recipient_id=?)
                     ORDER BY latest.id DESC LIMIT 1) last_message,
                    (SELECT latest.created_at
                     FROM technician_messages latest
                     WHERE (latest.sender_id=? AND latest.recipient_id=peer.id)
                        OR (latest.sender_id=peer.id AND latest.recipient_id=?)
                     ORDER BY latest.id DESC LIMIT 1) last_message_at,
                    (SELECT COUNT(*) FROM technician_messages unread
                     WHERE unread.sender_id=peer.id AND unread.recipient_id=? AND unread.read_at IS NULL) unread_count
             FROM users peer
             WHERE peer.role='technician' AND peer.is_active=1 AND peer.id<>?
               AND EXISTS (
                    SELECT 1 FROM technician_messages m
                    WHERE (m.sender_id=? AND m.recipient_id=peer.id)
                       OR (m.sender_id=peer.id AND m.recipient_id=?)
               )
             ORDER BY last_message_at DESC,peer.name"
        );
        $statement->execute([
            $technicianId,
            $technicianId,
            $technicianId,
            $technicianId,
            $technicianId,
            $technicianId,
            $technicianId,
            $technicianId,
        ]);
        return $statement->fetchAll();
    }

    public static function technicians(int $technicianId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT id,name FROM users
             WHERE role='technician' AND is_active=1 AND id<>?
             ORDER BY name,id"
        );
        $statement->execute([$technicianId]);
        return $statement->fetchAll();
    }

    public static function messagesWith(int $technicianId, int $peerId): array
    {
        if (!self::isActiveTechnician($technicianId) || !self::isActiveTechnician($peerId) || $technicianId === $peerId) {
            return [];
        }
        $markRead = Database::connection()->prepare(
            'UPDATE technician_messages SET read_at=NOW()
             WHERE sender_id=? AND recipient_id=? AND read_at IS NULL'
        );
        $markRead->execute([$peerId, $technicianId]);

        $statement = Database::connection()->prepare(
            'SELECT id,sender_id,recipient_id,body,read_at,created_at
             FROM technician_messages
             WHERE (sender_id=? AND recipient_id=?) OR (sender_id=? AND recipient_id=?)
             ORDER BY id DESC LIMIT 100'
        );
        $statement->execute([$technicianId, $peerId, $peerId, $technicianId]);
        return array_reverse($statement->fetchAll());
    }

    public static function send(int $senderId, int $recipientId, string $body): bool
    {
        if (
            $senderId === $recipientId
            || trim($body) === ''
            || strlen($body) > 5000
            || !self::isActiveTechnician($senderId)
            || !self::isActiveTechnician($recipientId)
        ) {
            return false;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare(
                'INSERT INTO technician_messages (sender_id,recipient_id,body) VALUES (?,?,?)'
            );
            $insert->execute([$senderId, $recipientId, trim($body)]);
            $sender = $pdo->prepare('SELECT name FROM users WHERE id=?');
            $sender->execute([$senderId]);
            $senderName = (string) $sender->fetchColumn();
            Notification::add(
                $recipientId,
                null,
                'private_message',
                'Nouveau message privé de ' . $senderName . '.'
            );
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function isActiveTechnician(int $id): bool
    {
        $statement = Database::connection()->prepare(
            "SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1"
        );
        $statement->execute([$id]);
        return $statement->fetchColumn() !== false;
    }
}
