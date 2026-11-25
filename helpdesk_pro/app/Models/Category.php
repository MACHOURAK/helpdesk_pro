<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Category
{
    public static function all(): array
    {
        return Database::connection()->query('SELECT * FROM categories ORDER BY name')->fetchAll();
    }

    public static function create(string $name, string $description): void
    {
        $statement = Database::connection()->prepare('INSERT INTO categories (name,description) VALUES (?,?)');
        $statement->execute([$name, $description]);
    }

    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare('SELECT * FROM categories WHERE id=?');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public static function update(int $id, string $name, string $description): bool
    {
        $check = Database::connection()->prepare('SELECT id FROM categories WHERE name=? AND id<>?');
        $check->execute([$name,$id]);
        if ($check->fetch()) return false;
        $statement = Database::connection()->prepare('UPDATE categories SET name=?,description=? WHERE id=?');
        $statement->execute([$name,$description,$id]);
        return true;
    }

    public static function deleteIfUnused(int $id): bool
    {
        $pdo = Database::connection();
        $count = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE category_id=?');
        $count->execute([$id]);
        if ((int) $count->fetchColumn() > 0) return false;
        $statement = $pdo->prepare('DELETE FROM categories WHERE id=?');
        $statement->execute([$id]);
        return true;
    }
}
