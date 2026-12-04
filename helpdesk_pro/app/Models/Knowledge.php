<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Knowledge
{
    public static function search(string $query = '', ?int $categoryId = null): array
    {
        $sql = 'SELECT k.*,c.name category_name
                FROM knowledge_articles k
                LEFT JOIN categories c ON c.id=k.category_id
                WHERE k.is_active=1';
        $parameters = [];
        if ($query !== '') {
            $sql .= ' AND (k.title LIKE :title_query OR k.content LIKE :content_query)';
            $like = '%' . $query . '%';
            $parameters['title_query'] = $like;
            $parameters['content_query'] = $like;
        }
        if ($categoryId !== null) {
            $sql .= ' AND k.category_id=:category_id';
            $parameters['category_id'] = $categoryId;
        }
        $statement = Database::connection()->prepare($sql . ' ORDER BY k.created_at DESC');
        $statement->execute($parameters);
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
