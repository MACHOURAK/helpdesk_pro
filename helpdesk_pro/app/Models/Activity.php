<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Activity
{
    public static function add(?int $userId, string $action, string $details): void
    {
        $statement = Database::connection()->prepare('INSERT INTO activity_log (user_id,action,details) VALUES (?,?,?)');
        $statement->execute([$userId,$action,$details]);
    }

    public static function all(): array
    {
        return Database::connection()->query(
            'SELECT a.*,u.name FROM activity_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT 200'
        )->fetchAll();
    }
}
