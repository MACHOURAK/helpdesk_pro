<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Ticket
{
    public static function stats(?array $user, ?string $from = null, ?string $to = null): array
    {
        [$where, $parameters] = self::scope($user);
        [$dateWhere, $dateParameters] = self::dateScope('t', $from, $to);
        $where .= $dateWhere;
        $parameters += $dateParameters;
        $statement = Database::connection()->prepare("SELECT status,priority,COUNT(*) total FROM tickets t WHERE t.deleted_at IS NULL $where GROUP BY status,priority");
        $statement->execute($parameters);
        $stats = [
            'total' => 0,
            'ouvert' => 0,
            'en_cours' => 0,
            'en_attente' => 0,
            'resolu' => 0,
            'annule' => 0,
            'urgent' => 0,
        ];
        foreach ($statement as $row) {
            $stats['total'] += (int) $row['total'];
            $stats[$row['status']] = ($stats[$row['status']] ?? 0) + (int) $row['total'];
            if ($row['priority'] === 'urgente') {
                $stats['urgent'] += (int) $row['total'];
            }
        }
        $stats['resolution_rate'] = $stats['total'] === 0
            ? 0
            : round($stats['resolu'] * 100 / $stats['total'], 2);
        $stats['by_status'] = [
            'ouvert' => $stats['ouvert'],
            'en_cours' => $stats['en_cours'],
            'en_attente' => $stats['en_attente'],
            'resolu' => $stats['resolu'],
            'annule' => $stats['annule'],
        ];
        return $stats;
    }

    public static function dailyStats(?array $user, ?string $from, ?string $to): array
    {
        [$scope, $parameters] = self::scope($user);
        [$dateWhere, $dateParameters] = self::dateScope('t', $from, $to);
        $parameters += $dateParameters;
        $statement = Database::connection()->prepare(
            "SELECT DATE(t.created_at) day,COUNT(*) total,
                    SUM(t.status='ouvert') ouvert,
                    SUM(t.status='en_cours') en_cours,
                    SUM(t.status='en_attente') en_attente,
                    SUM(t.status='resolu') resolu,
                    SUM(t.status='annule') annule
             FROM tickets t
             WHERE t.deleted_at IS NULL $scope $dateWhere
             GROUP BY DATE(t.created_at)
             ORDER BY day ASC"
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public static function technicianStats(?string $from, ?string $to): array
    {
        [$dateWhere, $parameters] = self::dateScope('t', $from, $to);
        $statement = Database::connection()->prepare(
            "SELECT u.id,u.name,COUNT(t.id) total,
                    COALESCE(SUM(t.status='ouvert'),0) ouvert,
                    COALESCE(SUM(t.status='en_cours'),0) en_cours,
                    COALESCE(SUM(t.status='en_attente'),0) en_attente,
                    COALESCE(SUM(t.status='resolu'),0) resolu,
                    COALESCE(SUM(t.status='annule'),0) annule
             FROM users u
             LEFT JOIN tickets t ON t.technician_id=u.id AND t.deleted_at IS NULL $dateWhere
             WHERE u.role='technician'
             GROUP BY u.id,u.name
             ORDER BY u.name"
        );
        $statement->execute($parameters);
        $technicians = $statement->fetchAll();
        foreach ($technicians as &$technician) {
            $technician['resolution_rate'] = (int) $technician['total'] === 0
                ? 0
                : round((int) $technician['resolu'] * 100 / (int) $technician['total'], 2);
        }
        unset($technician);
        return $technicians;
    }

    public static function technicianDashboardStats(int $technicianId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT status,COUNT(*) total
             FROM tickets
             WHERE technician_id=? AND deleted_at IS NULL
             GROUP BY status"
        );
        $statement->execute([$technicianId]);
        $stats = [
            'assigned' => 0,
            'to_process' => 0,
            'in_progress' => 0,
            'waiting' => 0,
            'resolved' => 0,
        ];
        foreach ($statement->fetchAll() as $row) {
            $count = (int) $row['total'];
            $stats['assigned'] += $count;
            $key = match ($row['status']) {
                'ouvert' => 'to_process',
                'en_cours' => 'in_progress',
                'en_attente' => 'waiting',
                'resolu' => 'resolved',
                default => null,
            };
            if ($key !== null) {
                $stats[$key] = $count;
            }
        }
        return $stats;
    }

    public static function technicianPriorities(int $technicianId, int $limit = 40): array
    {
        $limit = max(1, min($limit, 100));
        $statement = Database::connection()->prepare(
            "SELECT t.id,t.title,t.status,t.priority,t.created_at,
                    creator.name creator_name,tech.name technician_name,c.name category_name
             FROM tickets t
             JOIN users creator ON creator.id=t.user_id
             JOIN categories c ON c.id=t.category_id
             LEFT JOIN users tech ON tech.id=t.technician_id
             WHERE t.deleted_at IS NULL
               AND (t.technician_id=:technician_id OR t.technician_id IS NULL)
               AND t.status IN ('ouvert','en_cours','en_attente')
             ORDER BY FIELD(t.priority,'urgente','élevée','normale','faible'),
                      t.created_at ASC,t.id ASC
             LIMIT $limit"
        );
        $statement->execute(['technician_id' => $technicianId]);
        $now = new \DateTimeImmutable();
        $priorities = [];
        foreach ($statement->fetchAll() as $ticket) {
            $flags = [];
            $createdAt = new \DateTimeImmutable($ticket['created_at']);
            if ($ticket['priority'] === 'urgente') {
                $flags[] = 'Urgent';
            }
            if ($ticket['status'] === 'en_attente') {
                $flags[] = 'En attente d’action';
            }
            if ($createdAt <= $now->modify('-24 hours') && $ticket['status'] === 'ouvert') {
                $flags[] = 'Non traité depuis plus de 24 h';
            }
            if ($flags !== []) {
                $ticket['priority_flags'] = $flags;
                $priorities[] = $ticket;
            }
        }
        return array_slice($priorities, 0, 10);
    }

    public static function technicianRecentChanges(int $technicianId, int $limit = 5): array
    {
        $limit = max(1, min($limit, 20));
        $statement = Database::connection()->prepare(
            "SELECT h.ticket_id,t.title,h.action,h.new_status,h.created_at
             FROM ticket_history h
             JOIN tickets t ON t.id=h.ticket_id
             WHERE h.user_id=:technician_id
               AND t.technician_id=:assigned_technician_id
               AND t.deleted_at IS NULL
             ORDER BY h.created_at DESC,h.id DESC
             LIMIT $limit"
        );
        $statement->execute([
            'technician_id' => $technicianId,
            'assigned_technician_id' => $technicianId,
        ]);
        return $statement->fetchAll();
    }

    public static function technicianEmployeeReplies(int $technicianId, int $limit = 5): array
    {
        $limit = max(1, min($limit, 20));
        $statement = Database::connection()->prepare(
            "SELECT c.ticket_id,t.title,c.content,c.created_at,u.name employee_name
             FROM comments c
             JOIN tickets t ON t.id=c.ticket_id
             JOIN users u ON u.id=c.user_id
             WHERE t.technician_id=:technician_id
               AND t.deleted_at IS NULL
               AND c.is_internal=0
               AND u.role='employe'
             ORDER BY c.created_at DESC,c.id DESC
             LIMIT $limit"
        );
        $statement->execute(['technician_id' => $technicianId]);
        return $statement->fetchAll();
    }

    public static function technicianPersonalStats(
        int $technicianId,
        ?string $from,
        ?string $to
    ): array {
        $dateWhere = '';
        $parameters = ['technician_id' => $technicianId];
        if ($from !== null) {
            $dateWhere .= ' AND h.created_at>=:date_from';
            $parameters['date_from'] = $from . ' 00:00:00';
        }
        if ($to !== null) {
            $dateWhere .= ' AND h.created_at<DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $parameters['date_to'] = $to . ' 00:00:00';
        }
        $statement = Database::connection()->prepare(
            "SELECT COUNT(*) treated,
                    COALESCE(SUM(activity.resolved_at IS NOT NULL),0) resolved,
                    AVG(CASE WHEN activity.resolved_at IS NOT NULL
                        THEN TIMESTAMPDIFF(SECOND,activity.created_at,activity.resolved_at) END) average_resolution_seconds
             FROM (
                SELECT t.id,t.created_at,
                       MIN(CASE WHEN h.new_status='resolu' THEN h.created_at END) resolved_at
                FROM ticket_history h
                JOIN tickets t ON t.id=h.ticket_id
                WHERE h.user_id=:technician_id
                  AND t.deleted_at IS NULL $dateWhere
                GROUP BY t.id,t.created_at
             ) activity"
        );
        $statement->execute($parameters);
        $stats = $statement->fetch();
        return [
            'treated' => (int) $stats['treated'],
            'resolved' => (int) $stats['resolved'],
            'average_resolution_seconds' => $stats['average_resolution_seconds'] === null
                ? 0
                : (int) round((float) $stats['average_resolution_seconds']),
            'average_resolution_label' => self::durationLabel(
                $stats['average_resolution_seconds'] === null
                    ? 0
                    : (int) round((float) $stats['average_resolution_seconds'])
            ),
        ];
    }

    public static function technicianDailyStats(
        int $technicianId,
        ?string $from,
        ?string $to
    ): array {
        $dateWhere = '';
        $parameters = ['technician_id' => $technicianId];
        if ($from !== null) {
            $dateWhere .= ' AND h.created_at>=:date_from';
            $parameters['date_from'] = $from . ' 00:00:00';
        }
        if ($to !== null) {
            $dateWhere .= ' AND h.created_at<DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $parameters['date_to'] = $to . ' 00:00:00';
        }
        $statement = Database::connection()->prepare(
            "SELECT DATE(h.created_at) day,COUNT(DISTINCT t.id) tickets,
                    COUNT(DISTINCT CASE WHEN h.new_status='resolu' THEN t.id END) resolved
             FROM ticket_history h
             JOIN tickets t ON t.id=h.ticket_id
             WHERE h.user_id=:technician_id
               AND t.deleted_at IS NULL $dateWhere
             GROUP BY DATE(h.created_at)
             ORDER BY day"
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    private static function durationLabel(int $seconds): string
    {
        if ($seconds < 3600) {
            return (int) ceil($seconds / 60) . ' min';
        }
        return intdiv($seconds, 3600) . ' h ' . str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT);
    }

    public static function search(
        ?array $user,
        array $filters,
        int $page = 1,
        string $sort = 'updated_desc',
        bool $assignedToCurrentUser = false
    ): array
    {
        [$where, $parameters] = self::scope($user);
        if ($assignedToCurrentUser) {
            if ($user === null || !in_array($user['role'] ?? null, ['technician', 'admin'], true)) {
                $where .= ' AND 1=0';
            } else {
                $where .= ' AND t.technician_id=:assigned_to_current_user';
                $parameters['assigned_to_current_user'] = (int) $user['id'];
            }
        }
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
        $orderBy = match ($sort) {
            'created_asc' => 't.created_at ASC,t.id ASC',
            'created_desc' => 't.created_at DESC,t.id DESC',
            default => 't.updated_at DESC,t.id DESC',
        };
        $query = "SELECT t.*,c.name category_name,u.name creator_name,tech.name technician_name
                  FROM tickets t JOIN categories c ON c.id=t.category_id JOIN users u ON u.id=t.user_id
                  LEFT JOIN users tech ON tech.id=t.technician_id WHERE t.deleted_at IS NULL $where
                  ORDER BY $orderBy LIMIT $limit OFFSET $offset";
        $statement = Database::connection()->prepare($query);
        $statement->execute($parameters);
        return ['items' => $statement->fetchAll(), 'total' => $total, 'pages' => max(1, (int) ceil($total / $limit))];
    }

    public static function recentActivityForEmployee(int $employeeId, int $limit = 8): array
    {
        $limit = max(1, min($limit, 20));
        $statement = Database::connection()->prepare(
            "SELECT activity_type,ticket_id,title,details,occurred_at
             FROM (
                SELECT 'creation' activity_type,t.id ticket_id,t.title,
                       'Ticket créé' details,t.created_at occurred_at
                FROM tickets t
                WHERE t.user_id=:creation_user AND t.deleted_at IS NULL
                UNION ALL
                SELECT 'status' activity_type,t.id ticket_id,t.title,
                       CONCAT(h.action,CASE WHEN h.new_status IS NULL THEN '' ELSE CONCAT(' · ',REPLACE(h.new_status,'_',' ')) END) details,
                       h.created_at occurred_at
                FROM ticket_history h
                JOIN tickets t ON t.id=h.ticket_id
                WHERE t.user_id=:history_user AND t.deleted_at IS NULL
                UNION ALL
                SELECT 'reply' activity_type,t.id ticket_id,t.title,
                       CONCAT('Réponse de ',u.name) details,c.created_at occurred_at
                FROM comments c
                JOIN tickets t ON t.id=c.ticket_id
                JOIN users u ON u.id=c.user_id
                WHERE t.user_id=:comment_user AND t.deleted_at IS NULL
                  AND c.is_internal=0 AND u.role IN ('technician','admin')
             ) employee_activity
             ORDER BY occurred_at DESC
             LIMIT $limit"
        );
        $statement->execute([
            'creation_user' => $employeeId,
            'history_user' => $employeeId,
            'comment_user' => $employeeId,
        ]);
        return $statement->fetchAll();
    }

    public static function find(int $id, ?array $user = null): ?array
    {
        [$where, $parameters] = self::scope($user);
        $parameters['id'] = $id;
        $statement = Database::connection()->prepare('SELECT t.*,c.name category_name,u.name creator_name,tech.name technician_name FROM tickets t JOIN categories c ON c.id=t.category_id JOIN users u ON u.id=t.user_id LEFT JOIN users tech ON tech.id=t.technician_id WHERE t.deleted_at IS NULL AND t.id=:id' . $where);
        $statement->execute($parameters);
        return $statement->fetch() ?: null;
    }

    public static function softDelete(int $id): bool
    {
        $statement = Database::connection()->prepare('UPDATE tickets SET deleted_at=NOW(),updated_at=NOW() WHERE id=? AND deleted_at IS NULL');
        $statement->execute([$id]);
        return $statement->rowCount() > 0;
    }

    public static function permanentlyDelete(int $id): array
    {
        $pdo = Database::connection();
        $stagedFiles = [];
        $pdo->beginTransaction();
        try {
            $ticket = $pdo->prepare('SELECT id FROM tickets WHERE id=? AND deleted_at IS NOT NULL FOR UPDATE');
            $ticket->execute([$id]);
            if (!$ticket->fetch()) {
                $pdo->rollBack();
                return ['status' => 'not_in_trash'];
            }

            $attachmentStatement = $pdo->prepare('SELECT stored_name FROM attachments WHERE ticket_id=?');
            $attachmentStatement->execute([$id]);
            $uploadDirectory = dirname(__DIR__, 2) . '/private/uploads';
            foreach ($attachmentStatement->fetchAll() as $attachment) {
                $storedName = $attachment['stored_name'];
                if (
                    !is_string($storedName)
                    || !preg_match('/\A[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)?\z/', $storedName)
                ) {
                    throw new \RuntimeException('Le nom d’un fichier joint est invalide.');
                }
                $sourcePath = $uploadDirectory . '/' . $storedName;
                if (!is_file($sourcePath) && !is_link($sourcePath)) {
                    continue;
                }
                $stagedPath = $uploadDirectory . '/.delete-' . bin2hex(random_bytes(16));
                if (!rename($sourcePath, $stagedPath)) {
                    throw new \RuntimeException('Un fichier joint n’a pas pu être préparé pour suppression.');
                }
                $stagedFiles[] = ['source' => $sourcePath, 'staged' => $stagedPath];
            }

            foreach (Database::referencingForeignKeys('tickets') as $foreignKey) {
                if (strtoupper($foreignKey['delete_rule']) === 'SET NULL') {
                    continue;
                }
                $table = Database::quoteIdentifier($foreignKey['table_name']);
                $column = Database::quoteIdentifier($foreignKey['column_name']);
                $dependentRows = $pdo->prepare("DELETE FROM $table WHERE $column=?");
                $dependentRows->execute([$id]);
            }

            $delete = $pdo->prepare('DELETE FROM tickets WHERE id=? AND deleted_at IS NOT NULL');
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('Le ticket n’a pas pu être supprimé définitivement.');
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $restoreFailed = false;
            foreach (array_reverse($stagedFiles) as $file) {
                if ((file_exists($file['staged']) || is_link($file['staged'])) && !rename($file['staged'], $file['source'])) {
                    $restoreFailed = true;
                }
            }
            if ($restoreFailed) {
                error_log('Ticket deletion rollback could not restore one or more staged attachments.');
                throw new \RuntimeException('La suppression a été annulée, mais un fichier joint doit être restauré manuellement.', 0, $exception);
            }
            throw $exception;
        }

        $failedFileCleanup = false;
        foreach ($stagedFiles as $file) {
            if (!unlink($file['staged'])) {
                $failedFileCleanup = true;
                error_log('Ticket deletion could not remove a staged private attachment.');
            }
        }
        return ['status' => $failedFileCleanup ? 'deleted_file_cleanup_failed' : 'deleted'];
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

    public static function updateStatusByTechnician(int $id, int $technicianId, string $status): bool
    {
        if (!in_array($status, ['ouvert', 'en_cours', 'en_attente', 'resolu'], true)) {
            return false;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $actor = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $actor->execute([$technicianId]);
            if (!$actor->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $lock = $pdo->prepare(
                "SELECT status,user_id FROM tickets
                 WHERE id=? AND technician_id=? AND deleted_at IS NULL FOR UPDATE"
            );
            $lock->execute([$id, $technicianId]);
            $ticket = $lock->fetch();
            if (!$ticket || $ticket['status'] === $status) {
                $pdo->rollBack();
                return false;
            }

            $update = $pdo->prepare(
                'UPDATE tickets SET status=?,updated_at=NOW() WHERE id=? AND technician_id=?'
            );
            $update->execute([$status, $id, $technicianId]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            $history = $pdo->prepare(
                'INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)'
            );
            $history->execute([$id, $technicianId, $ticket['status'], $status, 'Modification du statut']);
            $pdo->commit();

            $notificationType = $status === 'resolu'
                ? 'ticket_resolved'
                : ($ticket['status'] === 'resolu' && $status === 'ouvert'
                    ? 'ticket_reopened'
                    : 'ticket_status');
            Notification::notifyTicketChange(
                $id,
                $notificationType,
                'Le statut du ticket #' . $id . ' est passé de '
                    . str_replace('_', ' ', $ticket['status']) . ' à '
                    . str_replace('_', ' ', $status) . '.',
                $technicianId
            );
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function assign(int $id, ?int $technicianId, int $userId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT technician_id,status,user_id FROM tickets WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $lock->execute([$id]);
            $ticket = $lock->fetch();
            if (!$ticket) {
                $pdo->rollBack();
                return false;
            }

            $newTechnicianId = $technicianId ?: null;
            if ($newTechnicianId !== null) {
                $technician = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='technician' AND is_active=1");
                $technician->execute([$newTechnicianId]);
                if (!$technician->fetchColumn()) {
                    $pdo->rollBack();
                    return false;
                }
            }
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
                Notification::markTicketAvailableReadForTechnicians($id);
                Notification::add((int) $ticket['user_id'], $id, 'assignment', 'Votre ticket #' . $id . ' a été affecté.');
                Notification::add($newTechnicianId, $id, 'ticket_assigned', 'Le ticket #' . $id . ' vous a été attribué.');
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
            $technician = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $technician->execute([$technicianId]);
            if (!$technician->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $lock = $pdo->prepare('SELECT status,technician_id,user_id FROM tickets WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $lock->execute([$id]);
            $ticket = $lock->fetch();

            if (
                !$ticket
                || $ticket['technician_id'] !== null
                || !in_array($ticket['status'], ['ouvert', 'en_cours', 'en_attente'], true)
            ) {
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
            Notification::markTicketAvailableReadForTechnicians($id);
            Notification::add($technicianId, $id, 'ticket_assigned', 'Le ticket #' . $id . ' vous est attribué.');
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

    public static function commentsForUser(int $id, array $user): array
    {
        $statement = Database::connection()->prepare(
            "SELECT c.id,c.ticket_id,c.user_id,c.content,c.is_internal,c.created_at,u.name
             FROM comments c
             JOIN users u ON u.id=c.user_id
             JOIN tickets t ON t.id=c.ticket_id
             WHERE c.ticket_id=? AND t.deleted_at IS NULL
               AND (c.is_internal=0 OR ?='admin'
                    OR (?='technician' AND t.technician_id=?))
             ORDER BY c.created_at,c.id"
        );
        $statement->execute([
            $id,
            $user['role'],
            $user['role'],
            (int) $user['id'],
        ]);
        return $statement->fetchAll();
    }

    public static function addTechnicianComment(
        int $ticketId,
        int $technicianId,
        string $content,
        bool $internal
    ): bool {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $actor = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $actor->execute([$technicianId]);
            if (!$actor->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $lock = $pdo->prepare(
                "SELECT 1 FROM tickets
                 WHERE id=? AND technician_id=? AND deleted_at IS NULL FOR UPDATE"
            );
            $lock->execute([$ticketId, $technicianId]);
            if (!$lock->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $insert = $pdo->prepare(
                'INSERT INTO comments (ticket_id,user_id,content,is_internal) VALUES (?,?,?,?)'
            );
            $insert->execute([$ticketId, $technicianId, $content, $internal ? 1 : 0]);
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function updatePriority(int $id, string $priority): void
    {
        $statement = Database::connection()->prepare('UPDATE tickets SET priority=?,updated_at=NOW() WHERE id=?');
        $statement->execute([$priority, $id]);
    }

    public static function updatePriorityByTechnician(int $id, int $technicianId, string $priority): bool
    {
        if (!in_array($priority, ['faible', 'normale', 'élevée', 'urgente'], true)) {
            return false;
        }
        $statement = Database::connection()->prepare(
            "UPDATE tickets t
             JOIN users u ON u.id=t.technician_id AND u.role='technician' AND u.is_active=1
             SET t.priority=?,t.updated_at=NOW()
             WHERE t.id=? AND t.technician_id=? AND t.deleted_at IS NULL"
        );
        $statement->execute([$priority, $id, $technicianId]);
        return $statement->rowCount() === 1;
    }

    public static function release(int $id, int $userId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $actor = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $actor->execute([$userId]);
            $lock = $pdo->prepare(
                'SELECT status FROM tickets WHERE id=? AND technician_id=? AND deleted_at IS NULL FOR UPDATE'
            );
            $lock->execute([$id, $userId]);
            $status = $lock->fetchColumn();
            if (!$actor->fetchColumn() || $status === false) {
                $pdo->rollBack();
                return false;
            }
            $update = $pdo->prepare(
                'UPDATE tickets SET technician_id=NULL,status="ouvert",updated_at=NOW() WHERE id=? AND technician_id=?'
            );
            $update->execute([$id, $userId]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            $history = $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
            $history->execute([$id,$userId,$status,'ouvert','Libération du ticket']);
            $pdo->commit();
            Notification::notifyAllAvailableTechnicians(
                $id,
                'Le ticket #' . $id . ' est de nouveau disponible.',
                true
            );
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    public static function transfer(
        int $id,
        int $fromTechnicianId,
        int $toTechnicianId,
        int $actorId,
        string $reason = ''
    ): bool
    {
        if ($fromTechnicianId === $toTechnicianId || $actorId !== $fromTechnicianId) {
            return false;
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $actor = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $actor->execute([$fromTechnicianId]);
            if (!$actor->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $lock = $pdo->prepare(
                'SELECT technician_id,status FROM tickets WHERE id=? AND deleted_at IS NULL FOR UPDATE'
            );
            $lock->execute([$id]);
            $ticket = $lock->fetch();
            if (!$ticket || (int) ($ticket['technician_id'] ?? 0) !== $fromTechnicianId) {
                $pdo->rollBack();
                return false;
            }
            $target = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $target->execute([$toTechnicianId]);
            if (!$target->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $update = $pdo->prepare(
                'UPDATE tickets SET technician_id=?,updated_at=NOW() WHERE id=? AND technician_id=?'
            );
            $update->execute([$toTechnicianId, $id, $fromTechnicianId]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            $history = $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)');
            $historyAction = 'Transfert du ticket';
            if ($reason !== '') {
                $historyAction .= ': ' . substr($reason, 0, 75);
            }
            $history->execute([$id, $actorId, $ticket['status'], $ticket['status'], $historyAction]);
            $pdo->commit();
            $reasonText = $reason === '' ? '' : ' Motif : ' . substr($reason, 0, 120);
            Notification::notifyTicketChange(
                $id,
                'ticket_transfer',
                'Le ticket #' . $id . ' vous a été transféré.' . $reasonText,
                $fromTechnicianId
            );
            Notification::add(
                $fromTechnicianId,
                $id,
                'ticket_transfer',
                'Le ticket #' . $id . ' a été transféré à un autre technicien.' . $reasonText
            );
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
            return ['', []];
        }
        return [' AND t.user_id = :scope_user', ['scope_user' => $user['id']]];
    }

    private static function dateScope(string $alias, ?string $from, ?string $to): array
    {
        $where = '';
        $parameters = [];
        if ($from !== null) {
            $where .= " AND $alias.created_at>=:date_from";
            $parameters['date_from'] = $from . ' 00:00:00';
        }
        if ($to !== null) {
            $where .= " AND $alias.created_at<DATE_ADD(:date_to, INTERVAL 1 DAY)";
            $parameters['date_to'] = $to . ' 00:00:00';
        }
        return [$where, $parameters];
    }
}
