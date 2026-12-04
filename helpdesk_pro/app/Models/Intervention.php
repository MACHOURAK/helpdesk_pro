<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Intervention
{
    public static function create(
        array $technician,
        int $ticketId,
        string $occurredAt,
        string $description,
        string $diagnosis,
        string $solution,
        string $result
    ): int {
        if ($technician['role'] !== 'technician') {
            throw new \DomainException('Seul un technicien peut ajouter une intervention.');
        }
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $actor = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $actor->execute([(int) $technician['id']]);
            $ticket = $pdo->prepare(
                'SELECT technician_id FROM tickets WHERE id=? AND deleted_at IS NULL FOR UPDATE'
            );
            $ticket->execute([$ticketId]);
            $ticketTechnicianId = $ticket->fetchColumn();
            if (
                !$actor->fetchColumn()
                || $ticketTechnicianId === false
                || (int) $ticketTechnicianId !== (int) $technician['id']
            ) {
                throw new \DomainException('Le ticket doit être affecté au technicien connecté.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO ticket_interventions
                    (ticket_id,technician_id,occurred_at,duration_minutes,description,diagnosis,solution,result)
                 VALUES (?,?,?,0,?,?,?,?)'
            );
            $statement->execute([
                $ticketId,
                (int) $technician['id'],
                $occurredAt,
                $description,
                $diagnosis,
                $solution,
                $result,
            ]);
            $interventionId = (int) $pdo->lastInsertId();
            self::commit($pdo, $savepoint);
            return $interventionId;
        } catch (\Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function updateOwn(
        int $interventionId,
        int $ticketId,
        int $technicianId,
        string $occurredAt,
        string $description,
        string $diagnosis,
        string $solution,
        string $result
    ): bool {
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $actor = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE");
            $actor->execute([$technicianId]);
            $report = $pdo->prepare(
                'SELECT i.id
                 FROM ticket_interventions i
                 JOIN tickets t ON t.id=i.ticket_id
                 WHERE i.id=? AND i.ticket_id=? AND i.technician_id=? AND t.deleted_at IS NULL
                 FOR UPDATE'
            );
            $report->execute([$interventionId, $ticketId, $technicianId]);
            if (!$actor->fetchColumn() || !$report->fetchColumn()) {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $update = $pdo->prepare(
                'UPDATE ticket_interventions
                 SET occurred_at=?,description=?,diagnosis=?,solution=?,result=?
                 WHERE id=? AND technician_id=?'
            );
            $update->execute([
                $occurredAt,
                $description,
                $diagnosis,
                $solution,
                $result,
                $interventionId,
                $technicianId,
            ]);
            self::commit($pdo, $savepoint);
            return true;
        } catch (\Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function forTicket(int $ticketId, array $user): array
    {
        [$scope, $parameters] = self::scope($user);
        $parameters['ticket_id'] = $ticketId;
        $statement = Database::connection()->prepare(
            'SELECT i.id,i.ticket_id,i.technician_id,i.occurred_at,i.description,i.diagnosis,
                    i.solution,i.result,i.created_at,u.name technician_name
             FROM ticket_interventions i
             JOIN tickets t ON t.id=i.ticket_id
             JOIN users u ON u.id=i.technician_id
             WHERE i.ticket_id=:ticket_id' . $scope . '
             ORDER BY i.occurred_at ASC,i.id ASC'
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public static function allForUser(array $user): array
    {
        $scope = '';
        $parameters = [];
        if ($user['role'] === 'technician') {
            $scope = ' AND t.deleted_at IS NULL';
        } elseif ($user['role'] !== 'admin') {
            $scope = ' AND 1=0';
        }
        $statement = Database::connection()->prepare(
            'SELECT i.id,i.ticket_id,i.technician_id,i.occurred_at,i.description,i.diagnosis,
                    i.solution,i.result,i.created_at,t.title ticket_title,t.deleted_at ticket_deleted_at,
                    u.name technician_name
             FROM ticket_interventions i
             JOIN tickets t ON t.id=i.ticket_id
             JOIN users u ON u.id=i.technician_id
             WHERE 1=1' . $scope . '
             ORDER BY i.occurred_at DESC,i.id DESC'
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public static function recentForTechnician(int $technicianId, int $limit = 5): array
    {
        $limit = max(1, min($limit, 20));
        $statement = Database::connection()->prepare(
            "SELECT i.id,i.ticket_id,i.occurred_at,i.description,
                    t.title ticket_title
             FROM ticket_interventions i
             JOIN tickets t ON t.id=i.ticket_id
             WHERE i.technician_id=:technician_id AND t.deleted_at IS NULL
             ORDER BY i.occurred_at DESC,i.id DESC
             LIMIT $limit"
        );
        $statement->execute(['technician_id' => $technicianId]);
        return $statement->fetchAll();
    }

    public static function technicianStats(
        int $technicianId,
        ?string $from,
        ?string $to
    ): array {
        $dateWhere = '';
        $parameters = ['technician_id' => $technicianId];
        if ($from !== null) {
            $dateWhere .= ' AND i.occurred_at>=:date_from';
            $parameters['date_from'] = $from . ' 00:00:00';
        }
        if ($to !== null) {
            $dateWhere .= ' AND i.occurred_at<DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $parameters['date_to'] = $to . ' 00:00:00';
        }
        $statement = Database::connection()->prepare(
            "SELECT COUNT(*) total
             FROM ticket_interventions i
             JOIN tickets t ON t.id=i.ticket_id
             WHERE i.technician_id=:technician_id
               AND t.deleted_at IS NULL $dateWhere"
        );
        $statement->execute($parameters);
        $stats = $statement->fetch();
        return [
            'count' => (int) $stats['total'],
        ];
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
            ' AND t.deleted_at IS NULL',
            [],
        ];
    }

    private static function begin(\PDO $pdo): ?string
    {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            return null;
        }
        $savepoint = 'intervention_' . bin2hex(random_bytes(6));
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
