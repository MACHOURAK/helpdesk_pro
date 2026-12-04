<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;
use PDO;
use Throwable;

final class ApprovalRequest
{
    public static function create(int $requesterId, array $data): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $requester = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='employe' AND is_active=1");
            $requester->execute([$requesterId]);
            if (!$requester->fetchColumn()) {
                throw new \RuntimeException('Demandeur invalide.');
            }

            $insert = $pdo->prepare(
                "INSERT INTO approval_requests (requester_id,title,description,priority,category_id,status)
                 VALUES (?,?,?,?,?,'pending')"
            );
            $insert->execute([
                $requesterId,
                $data['title'],
                $data['description'],
                $data['priority'],
                $data['category_id'],
            ]);
            $id = (int) $pdo->lastInsertId();
            self::addHistory($pdo, $id, $requesterId, 'submitted', null);
            Activity::add($requesterId, 'Demande de ticket soumise', 'Demande #' . $id);
            $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll();
            foreach ($admins as $admin) {
                Notification::add((int) $admin['id'], null, 'approval_request', 'Nouvelle demande d’approbation #' . $id . '.', $id);
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function cancel(int $id, int $requesterId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare("SELECT id FROM approval_requests WHERE id=? AND requester_id=? AND status='pending' FOR UPDATE");
            $lock->execute([$id, $requesterId]);
            if (!$lock->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $update = $pdo->prepare("UPDATE approval_requests SET status='cancelled',updated_at=NOW() WHERE id=? AND status='pending'");
            $update->execute([$id]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            self::addHistory($pdo, $id, $requesterId, 'cancelled', null);
            Activity::add($requesterId, 'Demande d’approbation annulée', 'Demande #' . $id);
            $pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function decide(int $id, int $adminId, bool $approve, ?string $comment = null): bool
    {
        if (!$approve && trim((string) $comment) === '') {
            return false;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $admin = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND is_active=1");
            $admin->execute([$adminId]);
            if (!$admin->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            $lock = $pdo->prepare("SELECT * FROM approval_requests WHERE id=? AND status='pending' FOR UPDATE");
            $lock->execute([$id]);
            $request = $lock->fetch();
            if (!$request || $request['ticket_id'] !== null) {
                $pdo->rollBack();
                return false;
            }

            $status = $approve ? 'approved' : 'rejected';
            $update = $pdo->prepare(
                'UPDATE approval_requests SET status=?,updated_at=NOW() WHERE id=? AND status=\'pending\' AND ticket_id IS NULL'
            );
            $update->execute([$status, $id]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            self::addHistory($pdo, $id, $adminId, $status, $approve ? null : trim((string) $comment));
            Activity::add(
                $adminId,
                $approve ? 'Demande d’approbation approuvée' : 'Demande d’approbation rejetée',
                'Demande #' . $id
            );
            $message = $approve
                ? 'Votre demande #' . $id . ' a été approuvée.'
                : 'Votre demande #' . $id . ' a été rejetée.';
            Notification::add((int) $request['requester_id'], null, 'approval_' . $status, $message, $id);
            $pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function createTicket(int $id, int $adminId): int|false
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $admin = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND is_active=1");
            $admin->execute([$adminId]);
            if (!$admin->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }

            $lock = $pdo->prepare(
                "SELECT * FROM approval_requests WHERE id=? AND status='approved' AND ticket_id IS NULL FOR UPDATE"
            );
            $lock->execute([$id]);
            $request = $lock->fetch();
            if (!$request) {
                $pdo->rollBack();
                return false;
            }

            $ticket = $pdo->prepare(
                'INSERT INTO tickets (title,description,priority,user_id,category_id) VALUES (?,?,?,?,?)'
            );
            $ticket->execute([
                $request['title'],
                $request['description'],
                $request['priority'],
                (int) $request['requester_id'],
                (int) $request['category_id'],
            ]);
            $ticketId = (int) $pdo->lastInsertId();
            $ticketHistory = $pdo->prepare(
                'INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,? ,NULL,?,?)'
            );
            $ticketHistory->execute([$ticketId, $adminId, 'ouvert', 'Ticket créé après approbation #' . $id]);

            $update = $pdo->prepare(
                "UPDATE approval_requests SET ticket_id=?,updated_at=NOW() WHERE id=? AND status='approved' AND ticket_id IS NULL"
            );
            $update->execute([$ticketId, $id]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }

            self::addHistory($pdo, $id, $adminId, 'ticket_created', null);
            Activity::add($adminId, 'Ticket créé après approbation', 'Demande #' . $id . ' · Ticket #' . $ticketId);
            Notification::add(
                (int) $request['requester_id'],
                $ticketId,
                'approval_ticket_created',
                'Un ticket a été créé à partir de votre demande #' . $id . '.',
                $id
            );
            Notification::notifyUsers('admin', $ticketId, 'ticket_available', 'Un nouveau ticket approuvé #' . $ticketId . ' est disponible.');
            Notification::notifyAllAvailableTechnicians($ticketId, 'Un nouveau ticket approuvé #' . $ticketId . ' est disponible.');

            $pdo->commit();
            return $ticketId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function find(int $id, ?int $requesterId = null): ?array
    {
        $sql = 'SELECT r.*,u.name requester_name,c.name category_name,t.title ticket_title
                FROM approval_requests r
                JOIN users u ON u.id=r.requester_id
                JOIN categories c ON c.id=r.category_id
                LEFT JOIN tickets t ON t.id=r.ticket_id
                WHERE r.id=?';
        $params = [$id];
        if ($requesterId !== null) {
            $sql .= ' AND r.requester_id=?';
            $params[] = $requesterId;
        }
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);
        return $statement->fetch() ?: null;
    }

    public static function history(int $id): array
    {
        $statement = Database::connection()->prepare(
            'SELECT h.*,u.name actor_name
             FROM approval_request_history h
             LEFT JOIN users u ON u.id=h.user_id
             WHERE h.approval_request_id=?
             ORDER BY h.created_at,h.id'
        );
        $statement->execute([$id]);
        return $statement->fetchAll();
    }

    public static function requesterHistory(int $id, int $requesterId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT h.event_type,h.created_at
             FROM approval_request_history h
             JOIN approval_requests r ON r.id=h.approval_request_id
             WHERE h.approval_request_id=? AND r.requester_id=?
             ORDER BY h.created_at,h.id'
        );
        $statement->execute([$id, $requesterId]);
        return $statement->fetchAll();
    }

    public static function search(?int $requesterId, array $filters, int $page = 1): array
    {
        $where = [];
        $params = [];
        if ($requesterId !== null) {
            $where[] = 'r.requester_id=:requester_id';
            $params['requester_id'] = $requesterId;
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'r.status=:status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(r.title LIKE :query OR CAST(r.id AS CHAR)=:request_id OR u.name LIKE :requester_name)';
            $query = '%' . $filters['q'] . '%';
            $params['query'] = $query;
            $params['request_id'] = $filters['q'];
            $params['requester_name'] = $query;
        }
        if (($filters['from'] ?? '') !== '') {
            $where[] = 'r.created_at>=:date_from';
            $params['date_from'] = $filters['from'] . ' 00:00:00';
        }
        if (($filters['to'] ?? '') !== '') {
            $where[] = 'r.created_at<:date_to';
            $params['date_to'] = date('Y-m-d', strtotime($filters['to'] . ' +1 day')) . ' 00:00:00';
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $pdo = Database::connection();
        $count = $pdo->prepare(
            'SELECT COUNT(*) FROM approval_requests r JOIN users u ON u.id=r.requester_id' . $whereSql
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $limit = 20;
        $pages = max(1, (int) ceil($total / $limit));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $limit;
        $statement = $pdo->prepare(
            'SELECT r.*,u.name requester_name,c.name category_name
             FROM approval_requests r
             JOIN users u ON u.id=r.requester_id
             JOIN categories c ON c.id=r.category_id'
             . $whereSql .
            ' ORDER BY r.created_at DESC,r.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $statement->execute($params);
        return ['items' => $statement->fetchAll(), 'total' => $total, 'pages' => $pages];
    }

    private static function addHistory(PDO $pdo, int $requestId, ?int $userId, string $event, ?string $comment): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO approval_request_history (approval_request_id,user_id,event_type,comment) VALUES (?,?,?,?)'
        );
        $statement->execute([$requestId, $userId, $event, $comment]);
    }
}
