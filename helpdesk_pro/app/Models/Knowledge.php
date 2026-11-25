<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Knowledge
{
    public static function search(string $query = ''): array
    {
        $pdo = Database::connection();
        if ($query === '') return $pdo->query("SELECT k.*,c.name category_name FROM knowledge_articles k LEFT JOIN categories c ON c.id=k.category_id WHERE k.is_active=1 ORDER BY k.created_at DESC")->fetchAll();
        $statement = $pdo->prepare("SELECT k.*,c.name category_name FROM knowledge_articles k LEFT JOIN categories c ON c.id=k.category_id WHERE k.is_active=1 AND (k.title LIKE ? OR k.content LIKE ?) ORDER BY k.created_at DESC");
        $like = '%' . $query . '%';
        $statement->execute([$like,$like]);
        return $statement->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare('SELECT k.*,c.name category_name FROM knowledge_articles k LEFT JOIN categories c ON c.id=k.category_id WHERE k.id=? AND k.is_active=1');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public static function create(int $authorId, ?int $categoryId, string $title, string $content): void
    {
        $statement = Database::connection()->prepare('INSERT INTO knowledge_articles (category_id,title,content,created_by) VALUES (?,?,?,?)');
        $statement->execute([$categoryId,$title,$content,$authorId]);
    }

    public static function update(int $id, ?int $categoryId, string $title, string $content): void
    {
        $statement = Database::connection()->prepare('UPDATE knowledge_articles SET category_id=?,title=?,content=? WHERE id=?');
        $statement->execute([$categoryId,$title,$content,$id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        $statement = Database::connection()->prepare('UPDATE knowledge_articles SET is_active=? WHERE id=?');
        $statement->execute([$active ? 1 : 0,$id]);
    }
}
