<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Ticket
{
    public static function stats(?array $user): array
    {
        [$where, $parameters] = self::scope($user);
        $statement = Database::connection()->prepare("SELECT status,priority,COUNT(*) total FROM tickets t WHERE t.deleted_at IS NULL $where GROUP BY status,priority");
        $statement->execute($parameters);
        $stats = ['total' => 0, 'ouvert' => 0, 'en_cours' => 0, 'resolu' => 0, 'urgent' => 0];
        foreach ($statement as $row) {
            $stats['total'] += (int) $row['total'];
            $stats[$row['status']] = ($stats[$row['status']] ?? 0) + (int) $row['total'];
            if ($row['priority'] === 'urgente') {
                $stats['urgent'] += (int) $row['total'];
            }
        }
        return $stats;
    }

    public static function search(?array $user, array $filters, int $page = 1): array
    {
        [$where, $parameters] = self::scope($user);
        if ($filters['q'] !== '') {
            $where .= ' AND (t.title LIKE :q OR CAST(t.id AS CHAR) = :id)';
            $parameters['q'] = '%' . $filters['q'] . '%';
            $parameters['id'] = $filters['q'];
        }
        foreach (['status', 'priority', 'category_id', 'technician_id'] as $field) {
            if ($filters[$field] !== '') {
                $where .= " AND t.$field = :$field";
                $parameters[$field] = $filters[$field];
            }
        }
        $count = Database::connection()->prepare("SELECT COUNT(*) FROM tickets t WHERE t.deleted_at IS NULL $where");
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $limit = 10;
        $offset = max(0, ($page - 1) * $limit);
        $query = "SELECT t.*,c.name category_name,u.name creator_name,tech.name technician_name
                  FROM tickets t JOIN categories c ON c.id=t.category_id JOIN users u ON u.id=t.user_id
                  LEFT JOIN users tech ON tech.id=t.technician_id WHERE t.deleted_at IS NULL $where
                  ORDER BY t.updated_at DESC LIMIT $limit OFFSET $offset";
        $statement = Database::connection()->prepare($query);
        $statement->execute($parameters);
        return ['items' => $statement->fetchAll(), 'total' => $total, 'pages' => max(1, (int) ceil($total / $limit))];
    }

    public static function find(int $id, ?array $user = null): ?array
    {
        [$where, $parameters] = self::scope($user);
        $parameters['id'] = $id;
        $statement = Database::connection()->prepare('SELECT t.*,c.name category_name,u.name creator_name,tech.name technician_name FROM tickets t JOIN categories c ON c.id=t.category_id JOIN users u ON u.id=t.user_id LEFT JOIN users tech ON tech.id=t.technician_id WHERE t.deleted_at IS NULL AND t.id=:id' . $where);
        $statement->execute($parameters);
        return $statement->fetch() ?: null;
    }

    public static function softDelete(int $id): void
    {
        $statement = Database::connection()->prepare('UPDATE tickets SET deleted_at=NOW(),updated_at=NOW() WHERE id=? AND deleted_at IS NULL');
        $statement->execute([$id]);
    }

    public static function restore(int $id): void
    {
        $statement = Database::connection()->prepare('UPDATE tickets SET deleted_at=NULL,updated_at=NOW() WHERE id=?');
        $statement->execute([$id]);
    }

    public static function trash(): array
    {
        $statement = Database::connection()->query(
            'SELECT t.*,c.name category_name,u.name creator_name,tech.name technician_name
             FROM tickets t JOIN categories c ON c.id=t.category_id JOIN users u ON u.id=t.user_id
             LEFT JOIN users tech ON tech.id=t.technician_id WHERE t.deleted_at IS NOT NULL
             ORDER BY t.deleted_at DESC'
        );
        return $statement->fetchAll();
    }

    public static function create(array $data): int
    {
        $statement = Database::connection()->prepare('INSERT INTO tickets (title,description,priority,user_id,category_id) VALUES (?,?,?,?,?)');
        $statement->execute([$data['title'], $data['description'], $data['priority'], $data['user_id'], $data['category_id']]);
        return (int) Database::connection()->lastInsertId();
    }

    public static function updateStatus(int $id, string $status, int $userId): void
    {
        $ticket = self::find($id);
        $statement = Database::connection()->prepare('UPDATE tickets SET status=?,updated_at=NOW() WHERE id=?');
        $statement->execute([$status, $id]);
        $history = Database::connection()->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
        $history->execute([$id, $userId, $ticket['status'], $status, 'Modification du statut']);
    }

    public static function assign(int $id, ?int $technicianId, int $userId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT technician_id,status,user_id FROM tickets WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $ticket = $lock->fetch();
            if (!$ticket) {
                $pdo->rollBack();
                return false;
            }

            $newTechnicianId = $technicianId ?: null;
            if ((int) ($ticket['technician_id'] ?? 0) === (int) ($newTechnicianId ?? 0)) {
                $pdo->rollBack();
                return false;
            }

            $update = $pdo->prepare('UPDATE tickets SET technician_id=?,updated_at=NOW() WHERE id=?');
            $update->execute([$newTechnicianId, $id]);

            $history = $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
            $history->execute([
                $id,
                $userId,
                $ticket['status'],
                $ticket['status'],
                $newTechnicianId ? 'Affectation du ticket' : 'Retrait d\'affectation',
            ]);
            $pdo->commit();
            if ($newTechnicianId) {
                Notification::add((int) $ticket['user_id'], $id, 'assignment', 'Votre ticket #' . $id . ' a été affecté.');
            }
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function takeInCharge(int $id, int $technicianId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT status,technician_id,user_id FROM tickets WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $ticket = $lock->fetch();

            if (!$ticket || $ticket['technician_id'] !== null) {
                $pdo->rollBack();
                return false;
            }

            $update = $pdo->prepare('UPDATE tickets SET technician_id=?,updated_at=NOW() WHERE id=? AND technician_id IS NULL');
            $update->execute([$technicianId, $id]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }

            $history = $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
            $history->execute([
                $id,
                $technicianId,
                $ticket['status'],
                $ticket['status'],
                'Prise en charge du ticket',
            ]);
            $pdo->commit();
            $technician = $pdo->prepare('SELECT name FROM users WHERE id=?');
            $technician->execute([$technicianId]);
            $technicianName = $technician->fetchColumn();
            Notification::add((int) $ticket['user_id'], $id, 'assignment', 'Votre ticket #' . $id . ' est pris en charge par ' . ($technicianName ?: 'un technicien') . '.');
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function addComment(int $id, int $userId, string $content): void
    {
        $statement = Database::connection()->prepare('INSERT INTO comments (ticket_id,user_id,content,is_internal) VALUES (?,?,?,0)');
        $statement->execute([$id, $userId, $content]);
    }

    public static function addInternalComment(int $id, int $userId, string $content): void
    {
        $statement = Database::connection()->prepare('INSERT INTO comments (ticket_id,user_id,content,is_internal) VALUES (?,?,?,1)');
        $statement->execute([$id, $userId, $content]);
    }

    public static function comments(int $id, bool $includeInternal = false): array
    {
        $internal = $includeInternal ? '' : ' AND c.is_internal=0';
        $statement = Database::connection()->prepare('SELECT c.*,u.name FROM comments c JOIN users u ON u.id=c.user_id WHERE c.ticket_id=?' . $internal . ' ORDER BY c.created_at');
        $statement->execute([$id]);
        return $statement->fetchAll();
    }

    public static function updatePriority(int $id, string $priority): void
    {
        $statement = Database::connection()->prepare('UPDATE tickets SET priority=?,updated_at=NOW() WHERE id=?');
        $statement->execute([$priority, $id]);
    }

    public static function release(int $id, int $userId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $ticket = self::find($id);
            if (!$ticket || (int) ($ticket['technician_id'] ?? 0) !== $userId) {
                $pdo->rollBack();
                return false;
            }
            $update = $pdo->prepare('UPDATE tickets SET technician_id=NULL,status="ouvert",updated_at=NOW() WHERE id=?');
            $update->execute([$id]);
            $history = $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
            $history->execute([$id,$userId,$ticket['status'],'ouvert','Libération du ticket']);
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    public static function transfer(int $id, int $fromTechnicianId, int $toTechnicianId, int $actorId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $ticket = self::find($id);
            if (!$ticket || (int) ($ticket['technician_id'] ?? 0) !== $fromTechnicianId) {
                $pdo->rollBack();
                return false;
            }
            $update = $pdo->prepare('UPDATE tickets SET technician_id=?,updated_at=NOW() WHERE id=?');
            $update->execute([$toTechnicianId,$id]);
            $history = $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
            $history->execute([$id,$actorId,$ticket['status'],$ticket['status'],'Transfert du ticket']);
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    public static function updateByEmployee(int $id, int $employeeId, array $data): bool
    {
        $ticket = self::find($id);
        if (!$ticket || (int) $ticket['user_id'] !== $employeeId || $ticket['technician_id'] !== null) {
            return false;
        }
        $statement = Database::connection()->prepare('UPDATE tickets SET title=?,description=?,priority=?,category_id=?,updated_at=NOW() WHERE id=?');
        $statement->execute([$data['title'],$data['description'],$data['priority'],(int) $data['category_id'],$id]);
        return true;
    }

    public static function setStatusByUser(int $id, int $userId, string $status): bool
    {
        $ticket = self::find($id);
        if (!$ticket || (int) $ticket['user_id'] !== $userId) {
            return false;
        }
        $allowed = match ($status) {
            'annule' => $ticket['technician_id'] === null,
            'ouvert' => $ticket['status'] === 'resolu',
            default => false,
        };
        if (!$allowed) return false;
        $statement = Database::connection()->prepare('UPDATE tickets SET status=?,updated_at=NOW() WHERE id=?');
        $statement->execute([$status,$id]);
        $history = Database::connection()->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
        $history->execute([$id,$userId,$ticket['status'],$status,$status === 'annule' ? 'Annulation du ticket' : 'Demande de réouverture']);
        return true;
    }

    private static function scope(?array $user): array
    {
        if (!$user || $user['role'] === 'admin') {
            return ['', []];
        }
        if ($user['role'] === 'technician') {
            return [' AND (t.technician_id = :scope_user OR t.technician_id IS NULL)', ['scope_user' => $user['id']]];
        }
        return [' AND t.user_id = :scope_user', ['scope_user' => $user['id']]];
    }
}
