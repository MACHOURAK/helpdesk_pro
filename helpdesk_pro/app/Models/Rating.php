<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Rating
{
    public static function forTicket(int $ticketId): ?array
    {
        $statement = Database::connection()->prepare('SELECT r.*,u.name technician_name FROM ticket_ratings r JOIN users u ON u.id=r.technician_id WHERE r.ticket_id=?');
        $statement->execute([$ticketId]);
        return $statement->fetch() ?: null;
    }

    public static function add(int $ticketId, int $employeeId, int $technicianId, int $rating, string $comment): bool
    {
        if ($rating < 1 || $rating > 5) return false;
        $pdo = Database::connection();
        $check = $pdo->prepare('SELECT id FROM ticket_ratings WHERE ticket_id=?');
        $check->execute([$ticketId]);
        if ($check->fetch()) return false;
        $statement = $pdo->prepare('INSERT INTO ticket_ratings (ticket_id,employee_id,technician_id,rating,comment) VALUES (?,?,?,?,?)');
        $statement->execute([$ticketId,$employeeId,$technicianId,$rating,$comment]);
        return true;
    }

    public static function averageForTechnician(int $technicianId): array
    {
        $statement = Database::connection()->prepare('SELECT COUNT(*) total,ROUND(AVG(rating),2) average FROM ticket_ratings WHERE technician_id=?');
        $statement->execute([$technicianId]);
        return $statement->fetch();
    }

    public static function forTechnician(int $technicianId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT r.rating,r.comment,r.created_at,r.ticket_id,
                    t.title ticket_title,e.name employee_name
             FROM ticket_ratings r
             JOIN tickets t ON t.id=r.ticket_id
             JOIN users e ON e.id=r.employee_id
             WHERE r.technician_id=?
             ORDER BY r.created_at DESC,r.id DESC'
        );
        $statement->execute([$technicianId]);
        return $statement->fetchAll();
    }
}
