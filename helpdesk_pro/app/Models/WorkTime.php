<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class WorkTime
{
    public static function active(int $ticketId, int $technicianId): ?array
    {
        $statement = Database::connection()->prepare("SELECT * FROM ticket_work_sessions WHERE ticket_id=? AND technician_id=? AND status!='finished' ORDER BY id DESC LIMIT 1");
        $statement->execute([$ticketId,$technicianId]);
        return $statement->fetch() ?: null;
    }

    public static function start(int $ticketId, int $technicianId): bool
    {
        $pdo = Database::connection();
        $active = $pdo->prepare("SELECT id FROM ticket_work_sessions WHERE ticket_id=? AND technician_id=? AND status!='finished'");
        $active->execute([$ticketId,$technicianId]);
        if ($active->fetch()) return false;
        $statement = $pdo->prepare("INSERT INTO ticket_work_sessions (ticket_id,technician_id,started_at,status) VALUES (?, ?,NOW(),'running')");
        $statement->execute([$ticketId,$technicianId]);
        return true;
    }

    public static function pause(int $ticketId, int $technicianId): bool
    {
        $session = self::active($ticketId,$technicianId);
        if (!$session || $session['status'] !== 'running') return false;
        $elapsed = (int) $session['elapsed_seconds'] + max(0, time() - strtotime($session['started_at']));
        $statement = Database::connection()->prepare("UPDATE ticket_work_sessions SET status='paused',elapsed_seconds=?,started_at=NOW() WHERE id=?");
        $statement->execute([$elapsed,$session['id']]);
        return true;
    }

    public static function resume(int $ticketId, int $technicianId): bool
    {
        $session = self::active($ticketId,$technicianId);
        if (!$session || $session['status'] !== 'paused') return false;
        $statement = Database::connection()->prepare("UPDATE ticket_work_sessions SET status='running',started_at=NOW() WHERE id=?");
        $statement->execute([$session['id']]);
        return true;
    }

    public static function finish(int $ticketId, int $technicianId): bool
    {
        $session = self::active($ticketId,$technicianId);
        if (!$session) return false;
        $elapsed = (int) $session['elapsed_seconds'];
        if ($session['status'] === 'running') $elapsed += max(0, time() - strtotime($session['started_at']));
        $statement = Database::connection()->prepare("UPDATE ticket_work_sessions SET status='finished',elapsed_seconds=?,ended_at=NOW() WHERE id=?");
        $statement->execute([$elapsed,$session['id']]);
        return true;
    }

    public static function total(int $ticketId): int
    {
        $statement = Database::connection()->prepare('SELECT COALESCE(SUM(elapsed_seconds),0) FROM ticket_work_sessions WHERE ticket_id=?');
        $statement->execute([$ticketId]);
        return (int) $statement->fetchColumn();
    }

    public static function technicianTotal(int $technicianId): int
    {
        $statement = Database::connection()->prepare('SELECT COALESCE(SUM(elapsed_seconds),0) FROM ticket_work_sessions WHERE technician_id=?');
        $statement->execute([$technicianId]);
        return (int) $statement->fetchColumn();
    }
}
