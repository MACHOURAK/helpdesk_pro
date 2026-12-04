<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;
use PDO;
use Throwable;

final class Asset
{
    private const TABLES = ['assets', 'asset_history', 'ticket_assets'];

    private const CATEGORIES = [
        'ordinateur_fixe' => 'Ordinateur fixe',
        'ordinateur_portable' => 'Ordinateur portable',
        'ecran' => 'Écran',
        'imprimante' => 'Imprimante',
        'telephone' => 'Téléphone',
        'serveur' => 'Serveur',
        'equipement_reseau' => 'Équipement réseau',
        'peripherique' => 'Périphérique',
        'autre' => 'Autre',
    ];

    private const STATUSES = [
        'available' => 'Disponible',
        'assigned' => 'Attribué',
        'repair' => 'En réparation',
        'out_of_service' => 'Hors service',
        'archived' => 'Archivé',
    ];

    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    public static function statuses(): array
    {
        return self::STATUSES;
    }

    public static function isInstalled(): bool
    {
        $statement = Database::connection()->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema=DATABASE() AND table_name IN (?,?,?)'
        );
        $statement->execute(self::TABLES);
        return (int) $statement->fetchColumn() === count(self::TABLES);
    }

    public static function stats(): array
    {
        $row = Database::connection()->query(
            "SELECT COUNT(*) total,
                    SUM(status='available') available,
                    SUM(status='assigned') assigned,
                    SUM(status='repair') repair,
                    SUM(status='out_of_service') out_of_service,
                    SUM(status='archived') archived
             FROM assets"
        )->fetch();
        return array_map('intval', $row ?: []);
    }

    public static function search(array $filters, int $page = 1): array
    {
        $where = ['1=1'];
        $parameters = [];
        if ($filters['q'] !== '') {
            $where[] = '(a.name LIKE :name_query OR a.brand LIKE :brand_query OR a.model LIKE :model_query
                         OR a.serial_number LIKE :serial_query OR a.inventory_number LIKE :inventory_query
                         OR CAST(a.id AS CHAR)=:asset_id)';
            $query = '%' . $filters['q'] . '%';
            $parameters['name_query'] = $query;
            $parameters['brand_query'] = $query;
            $parameters['model_query'] = $query;
            $parameters['serial_query'] = $query;
            $parameters['inventory_query'] = $query;
            $parameters['asset_id'] = $filters['q'];
        }
        foreach (['category', 'status', 'assigned_user_id'] as $field) {
            if ($filters[$field] !== '') {
                $where[] = "a.$field=:$field";
                $parameters[$field] = $filters[$field];
            }
        }

        $whereSql = implode(' AND ', $where);
        $pdo = Database::connection();
        $count = $pdo->prepare("SELECT COUNT(*) FROM assets a WHERE $whereSql");
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $limit = 20;
        $pages = max(1, (int) ceil($total / $limit));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $limit;
        $statement = $pdo->prepare(
            "SELECT a.*,u.name assigned_user_name
             FROM assets a LEFT JOIN users u ON u.id=a.assigned_user_id
             WHERE $whereSql
             ORDER BY a.updated_at DESC,a.id DESC
             LIMIT $limit OFFSET $offset"
        );
        $statement->execute($parameters);
        return ['items' => $statement->fetchAll(), 'total' => $total, 'pages' => $pages];
    }

    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT a.*,u.name assigned_user_name,creator.name created_by_name
             FROM assets a
             LEFT JOIN users u ON u.id=a.assigned_user_id
             LEFT JOIN users creator ON creator.id=a.created_by
             WHERE a.id=?'
        );
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public static function assignedToUser(int $userId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT id,name,category,brand,model,inventory_number,status
             FROM assets
             WHERE assigned_user_id=? AND status<>\'archived\'
             ORDER BY name,id'
        );
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public static function technicianSearch(string $query = ''): array
    {
        $statement = Database::connection()->prepare(
            "SELECT id,name,category,brand,model,inventory_number,status,location
             FROM assets
             WHERE status<>'archived'
               AND (?='' OR name LIKE ? OR brand LIKE ? OR model LIKE ? OR inventory_number LIKE ?)
             ORDER BY name,id
             LIMIT 100"
        );
        $term = '%' . $query . '%';
        $statement->execute([$query, $term, $term, $term, $term]);
        return $statement->fetchAll();
    }

    public static function findForTechnician(int $id): ?array
    {
        $statement = Database::connection()->prepare(
            "SELECT id,name,category,brand,model,serial_number,inventory_number,status,location,description,updated_at
             FROM assets WHERE id=? AND status<>'archived'"
        );
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public static function reportIssue(int $assetId, int $technicianId, string $description): bool
    {
        $description = trim($description);
        if ($description === '' || strlen($description) > 4500) {
            return false;
        }
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $actor = $pdo->prepare(
                "SELECT id FROM users WHERE id=? AND role='technician' AND is_active=1 FOR UPDATE"
            );
            $actor->execute([$technicianId]);
            if (!$actor->fetchColumn()) {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $lock = $pdo->prepare(
                "SELECT status FROM assets WHERE id=? AND status<>'archived' FOR UPDATE"
            );
            $lock->execute([$assetId]);
            $asset = $lock->fetch();
            if (!$asset) {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $update = $pdo->prepare("UPDATE assets SET status='repair',updated_at=NOW() WHERE id=?");
            $update->execute([$assetId]);
            self::addHistory(
                $pdo,
                $assetId,
                $technicianId,
                'reported_issue',
                $asset['status'],
                'repair',
                null,
                null,
                'Signalement de panne : ' . substr($description, 0, 460)
            );
            self::commit($pdo, $savepoint);
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function activeUsers(): array
    {
        return Database::connection()->query(
            "SELECT id,name,email,role FROM users WHERE is_active=1 ORDER BY name,id"
        )->fetchAll();
    }

    public static function activeUserExists(int $userId): bool
    {
        $statement = Database::connection()->prepare('SELECT 1 FROM users WHERE id=? AND is_active=1');
        $statement->execute([$userId]);
        return $statement->fetchColumn() !== false;
    }

    public static function identifiersAvailable(?string $serialNumber, ?string $inventoryNumber, ?int $exceptId = null): bool
    {
        $pdo = Database::connection();
        foreach (['serial_number' => $serialNumber, 'inventory_number' => $inventoryNumber] as $field => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $sql = "SELECT id FROM assets WHERE $field=?";
            $parameters = [$value];
            if ($exceptId !== null) {
                $sql .= ' AND id<>?';
                $parameters[] = $exceptId;
            }
            $statement = $pdo->prepare($sql . ' LIMIT 1');
            $statement->execute($parameters);
            if ($statement->fetchColumn() !== false) {
                return false;
            }
        }
        return true;
    }

    public static function create(array $data, int $actorId): int
    {
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $statement = $pdo->prepare(
                'INSERT INTO assets
                    (name,category,brand,model,serial_number,inventory_number,purchased_on,purchase_price,
                     warranty_until,status,location,assigned_user_id,description,created_by)
                 VALUES
                    (:name,:category,:brand,:model,:serial_number,:inventory_number,:purchased_on,:purchase_price,
                     :warranty_until,:status,:location,:assigned_user_id,:description,:created_by)'
            );
            $statement->execute($data + ['created_by' => $actorId]);
            $id = (int) $pdo->lastInsertId();
            self::addHistory($pdo, $id, $actorId, 'created', null, $data['status'], null, null, 'Équipement créé.');
            if ($data['assigned_user_id'] !== null) {
                self::addHistory(
                    $pdo,
                    $id,
                    $actorId,
                    'assigned',
                    $data['status'],
                    $data['status'],
                    null,
                    (int) $data['assigned_user_id'],
                    'Équipement attribué lors de sa création.'
                );
            }
            self::commit($pdo, $savepoint);
            return $id;
        } catch (Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function update(int $id, array $data, int $actorId): bool
    {
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $lock = $pdo->prepare('SELECT status,assigned_user_id FROM assets WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $current = $lock->fetch();
            if (!$current || $current['status'] === 'archived') {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $statement = $pdo->prepare(
                'UPDATE assets SET name=:name,category=:category,brand=:brand,model=:model,
                    serial_number=:serial_number,inventory_number=:inventory_number,purchased_on=:purchased_on,
                    purchase_price=:purchase_price,warranty_until=:warranty_until,status=:status,
                    location=:location,assigned_user_id=:assigned_user_id,description=:description
                 WHERE id=:id'
            );
            $statement->execute($data + ['id' => $id]);
            $newUserId = $data['assigned_user_id'];
            if ((int) ($current['assigned_user_id'] ?? 0) !== (int) ($newUserId ?? 0)) {
                $event = empty($current['assigned_user_id'])
                    ? 'assigned'
                    : (empty($newUserId) ? 'returned' : 'user_changed');
                self::addHistory(
                    $pdo,
                    $id,
                    $actorId,
                    $event,
                    $current['status'],
                    $data['status'],
                    $current['assigned_user_id'] === null ? null : (int) $current['assigned_user_id'],
                    $newUserId === null ? null : (int) $newUserId,
                    'Utilisateur associé modifié.'
                );
            }
            if ($current['status'] !== $data['status']) {
                self::addHistory(
                    $pdo,
                    $id,
                    $actorId,
                    $data['status'] === 'archived' ? 'archived' : 'status_changed',
                    $current['status'],
                    $data['status'],
                    $newUserId === null ? null : (int) $newUserId,
                    $newUserId === null ? null : (int) $newUserId,
                    'État de l’équipement modifié.'
                );
            }
            self::commit($pdo, $savepoint);
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function archive(int $id, int $actorId): bool
    {
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $lock = $pdo->prepare('SELECT status,assigned_user_id FROM assets WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $asset = $lock->fetch();
            if (!$asset || $asset['status'] === 'archived') {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $pdo->prepare("UPDATE assets SET status='archived' WHERE id=?")->execute([$id]);
            self::addHistory(
                $pdo,
                $id,
                $actorId,
                'archived',
                $asset['status'],
                'archived',
                $asset['assigned_user_id'] === null ? null : (int) $asset['assigned_user_id'],
                $asset['assigned_user_id'] === null ? null : (int) $asset['assigned_user_id'],
                'Équipement archivé.'
            );
            self::commit($pdo, $savepoint);
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function linkTicket(int $ticketId, int $assetId, int $actorId): bool
    {
        $pdo = Database::connection();
        $savepoint = self::begin($pdo);
        try {
            $ticket = $pdo->prepare('SELECT id FROM tickets WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $ticket->execute([$ticketId]);
            $asset = $pdo->prepare("SELECT id FROM assets WHERE id=? AND status<>'archived' FOR UPDATE");
            $asset->execute([$assetId]);
            if (!$ticket->fetchColumn() || !$asset->fetchColumn()) {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $existing = $pdo->prepare('SELECT 1 FROM ticket_assets WHERE ticket_id=? AND asset_id=?');
            $existing->execute([$ticketId, $assetId]);
            if ($existing->fetchColumn()) {
                self::rollback($pdo, $savepoint);
                return false;
            }
            $insert = $pdo->prepare('INSERT INTO ticket_assets (ticket_id,asset_id,linked_by) VALUES (?,?,?)');
            $insert->execute([$ticketId, $assetId, $actorId]);
            self::addHistory($pdo, $assetId, $actorId, 'ticket_linked', null, null, null, null, 'Associé au ticket #' . $ticketId . '.');
            self::commit($pdo, $savepoint);
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo, $savepoint);
            throw $exception;
        }
    }

    public static function forTicket(int $ticketId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT a.id,a.name,a.category,a.inventory_number,a.status
             FROM ticket_assets ta JOIN assets a ON a.id=ta.asset_id
             WHERE ta.ticket_id=? ORDER BY a.name,a.id"
        );
        $statement->execute([$ticketId]);
        return $statement->fetchAll();
    }

    public static function availableForLink(int $ticketId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT a.id,a.name,a.category,a.inventory_number
             FROM assets a
             WHERE a.status<>'archived'
               AND NOT EXISTS (
                    SELECT 1 FROM ticket_assets ta
                    WHERE ta.ticket_id=? AND ta.asset_id=a.id
               )
             ORDER BY a.name,a.id"
        );
        $statement->execute([$ticketId]);
        return $statement->fetchAll();
    }

    public static function ticketsForAsset(int $assetId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT t.id,t.title,t.status,t.priority,t.created_at
             FROM ticket_assets ta JOIN tickets t ON t.id=ta.ticket_id
             WHERE ta.asset_id=? AND t.deleted_at IS NULL ORDER BY t.created_at DESC,t.id DESC"
        );
        $statement->execute([$assetId]);
        return $statement->fetchAll();
    }

    public static function interventionsForAsset(int $assetId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT i.id,i.ticket_id,i.occurred_at,i.description,i.diagnosis,
                    i.solution,i.result,u.name technician_name,t.title ticket_title
             FROM ticket_assets ta
             JOIN ticket_interventions i ON i.ticket_id=ta.ticket_id
             JOIN users u ON u.id=i.technician_id
             JOIN tickets t ON t.id=i.ticket_id
             WHERE ta.asset_id=? AND t.deleted_at IS NULL
             ORDER BY i.occurred_at DESC,i.id DESC'
        );
        $statement->execute([$assetId]);
        return $statement->fetchAll();
    }

    public static function history(int $assetId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT h.*,actor.name actor_name,old_user.name old_user_name,new_user.name new_user_name
             FROM asset_history h
             LEFT JOIN users actor ON actor.id=h.actor_id
             LEFT JOIN users old_user ON old_user.id=h.old_user_id
             LEFT JOIN users new_user ON new_user.id=h.new_user_id
             WHERE h.asset_id=? ORDER BY h.created_at DESC,h.id DESC'
        );
        $statement->execute([$assetId]);
        return $statement->fetchAll();
    }

    public static function recordTicketIntervention(int $ticketId, int $actorId): void
    {
        $statement = Database::connection()->prepare(
            'SELECT asset_id FROM ticket_assets WHERE ticket_id=?'
        );
        $statement->execute([$ticketId]);
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $assetId) {
            self::addHistory(
                Database::connection(),
                (int) $assetId,
                $actorId,
                'intervention',
                null,
                null,
                null,
                null,
                'Intervention enregistrée sur le ticket #' . $ticketId . '.'
            );
        }
    }

    private static function addHistory(
        PDO $pdo,
        int $assetId,
        int $actorId,
        string $event,
        ?string $oldStatus,
        ?string $newStatus,
        ?int $oldUserId,
        ?int $newUserId,
        string $details
    ): void {
        $statement = $pdo->prepare(
            'INSERT INTO asset_history
                (asset_id,actor_id,event_type,old_status,new_status,old_user_id,new_user_id,details)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $statement->execute([$assetId, $actorId, $event, $oldStatus, $newStatus, $oldUserId, $newUserId, $details]);
    }

    private static function begin(PDO $pdo): ?string
    {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            return null;
        }
        $savepoint = 'asset_' . bin2hex(random_bytes(6));
        $pdo->exec('SAVEPOINT ' . $savepoint);
        return $savepoint;
    }

    private static function commit(PDO $pdo, ?string $savepoint): void
    {
        if ($savepoint === null) {
            $pdo->commit();
            return;
        }
        $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
    }

    private static function rollback(PDO $pdo, ?string $savepoint): void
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
