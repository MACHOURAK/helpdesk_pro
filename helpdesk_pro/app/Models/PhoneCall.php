<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class PhoneCall
{
    public static function create(
        string $callerName,
        ?string $phoneNumber,
        string $direction,
        string $calledAt,
        ?int $durationMinutes,
        string $reason,
        string $summary,
        string $outcome,
        ?int $ticketId,
        array $user
    ): int {
        if (!in_array($user['role'], ['technician', 'admin'], true)) {
            throw new \DomainException('Cet utilisateur ne peut pas enregistrer un appel.');
        }
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $actor = $pdo->prepare('SELECT 1 FROM users WHERE id=? AND role=? AND is_active=1 FOR UPDATE');
            $actor->execute([(int) $user['id'], $user['role']]);
            if (!$actor->fetchColumn()) {
                throw new \DomainException('Un compte actif est requis pour enregistrer un appel.');
            }
            if ($ticketId !== null) {
                $ticket = $pdo->prepare(
                    'SELECT technician_id FROM tickets WHERE id=? AND deleted_at IS NULL FOR UPDATE'
                );
                $ticket->execute([$ticketId]);
                $assignedTechnicianId = $ticket->fetchColumn();
                if (
                    $assignedTechnicianId === false
                    || ($user['role'] === 'technician' && (int) $assignedTechnicianId !== (int) $user['id'])
                ) {
                    throw new \DomainException('Cet utilisateur ne peut pas associer un appel à ce ticket.');
                }
            }
            $statement = $pdo->prepare(
                'INSERT INTO phone_calls
                    (caller_name,phone_number,direction,called_at,duration_minutes,reason,summary,outcome,ticket_id,created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            $statement->execute([
                $callerName,
                $phoneNumber,
                $direction,
                $calledAt,
                $durationMinutes,
                $reason,
                $summary,
                $outcome,
                $ticketId,
                (int) $user['id'],
            ]);
            $callId = (int) $pdo->lastInsertId();
            self::commit($pdo, $savepoint);
            return $callId;
        } catch (\Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function search(array $user, array $filters, int $page = 1): array
    {
        [$where, $parameters] = self::scope($user);
        if ($filters['q'] !== '') {
            $where .= ' AND (p.caller_name LIKE :query_caller
                OR p.phone_number LIKE :query_phone
                OR p.reason LIKE :query_reason
                OR p.summary LIKE :query_summary
                OR p.outcome LIKE :query_outcome)';
            $like = '%' . $filters['q'] . '%';
            $parameters += [
                'query_caller' => $like,
                'query_phone' => $like,
                'query_reason' => $like,
                'query_summary' => $like,
                'query_outcome' => $like,
            ];
        }
        if ($filters['direction'] !== '') {
            $where .= ' AND p.direction=:direction';
            $parameters['direction'] = $filters['direction'];
        }
        if (($filters['ticket_id'] ?? '') !== '') {
            $where .= ' AND p.ticket_id=:ticket_id';
            $parameters['ticket_id'] = (int) $filters['ticket_id'];
        }
        if (($filters['created_by'] ?? '') !== '') {
            $where .= ' AND p.created_by=:created_by';
            $parameters['created_by'] = (int) $filters['created_by'];
        }
        if ($filters['from'] !== '') {
            $where .= ' AND p.called_at>=:date_from';
            $parameters['date_from'] = $filters['from'] . ' 00:00:00';
        }
        if ($filters['to'] !== '') {
            $where .= ' AND p.called_at<DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $parameters['date_to'] = $filters['to'] . ' 00:00:00';
        }

        $pdo = Database::connection();
        $count = $pdo->prepare(
            'SELECT COUNT(*)
             FROM phone_calls p
             LEFT JOIN tickets t ON t.id=p.ticket_id
             WHERE 1=1' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $limit = 20;
        $page = max(1, $page);
        $offset = ($page - 1) * $limit;
        $statement = $pdo->prepare(
            'SELECT p.*,creator.name creator_name,t.title ticket_title,t.deleted_at ticket_deleted_at
             FROM phone_calls p
             LEFT JOIN users creator ON creator.id=p.created_by
             LEFT JOIN tickets t ON t.id=p.ticket_id
             WHERE 1=1' . $where . '
             ORDER BY p.called_at DESC,p.id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $statement->execute($parameters);
        return [
            'items' => $statement->fetchAll(),
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $limit)),
        ];
    }

    public static function forTicket(int $ticketId, array $user): array
    {
        [$scope, $parameters] = self::scope($user);
        $parameters['ticket_id'] = $ticketId;
        $statement = Database::connection()->prepare(
            'SELECT p.*,creator.name creator_name
             FROM phone_calls p
             LEFT JOIN tickets t ON t.id=p.ticket_id
             LEFT JOIN users creator ON creator.id=p.created_by
             WHERE p.ticket_id=:ticket_id' . $scope . '
             ORDER BY p.called_at ASC,p.id ASC'
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public static function recentForTechnician(int $technicianId, int $limit = 5): array
    {
        $limit = max(1, min($limit, 20));
        $statement = Database::connection()->prepare(
            "SELECT p.id,p.ticket_id,p.caller_name,p.direction,p.called_at,p.reason,p.summary,
                    t.title ticket_title
             FROM phone_calls p
             LEFT JOIN tickets t ON t.id=p.ticket_id
             WHERE p.created_by=:technician_id
             ORDER BY p.called_at DESC,p.id DESC
             LIMIT $limit"
        );
        $statement->execute(['technician_id' => $technicianId]);
        return $statement->fetchAll();
    }

    private static function scope(array $user): array
    {
        if ($user['role'] === 'admin') {
            return ['', []];
        }
        if ($user['role'] !== 'technician') {
            return [' AND 1=0', []];
        }
        return [
            ' AND (
                (p.ticket_id IS NULL AND p.created_by=:creator_id)
                OR EXISTS (
                    SELECT 1
                    FROM tickets scoped_ticket
                    WHERE scoped_ticket.id=p.ticket_id
                      AND scoped_ticket.deleted_at IS NULL
                      AND scoped_ticket.technician_id=:ticket_technician_id
                )
             )',
            [
                'creator_id' => (int) $user['id'],
                'ticket_technician_id' => (int) $user['id'],
            ],
        ];
    }

    private static function begin(\PDO $pdo): ?string
    {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            return null;
        }
        $savepoint = 'phone_call_' . bin2hex(random_bytes(6));
        $pdo->exec('SAVEPOINT ' . $savepoint);
        return $savepoint;
    }

    private static function commit(\PDO $pdo, ?string $savepoint): void
    {
        if ($savepoint === null) {
            $pdo->commit();
            return;
        }
        $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
    }

    private static function rollback(\PDO $pdo, ?string $savepoint): void
    {
        if ($savepoint === null) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return;
        }
        $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
        $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
    }
}
