<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class Attachment
{
    public static function forTicket(int $ticketId): array
    {
        $statement = Database::connection()->prepare('SELECT * FROM attachments WHERE ticket_id=? ORDER BY created_at DESC');
        $statement->execute([$ticketId]);
        return $statement->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare('SELECT * FROM attachments WHERE id=?');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public static function add(int $ticketId, int $userId, array $file): ?int
    {
        $allowed = ['application/pdf','image/jpeg','image/png','image/webp','text/plain'];
        $maxSize = 5 * 1024 * 1024;
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > $maxSize || !in_array($file['type'], $allowed, true)) {
            return null;
        }
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $allowedExtensions = ['pdf','jpg','jpeg','png','webp','txt'];
        if (!in_array(strtolower($extension), $allowedExtensions, true)) {
            return null;
        }
        $directory = dirname(__DIR__, 2) . '/private/uploads';
        if (!is_dir($directory)) mkdir($directory, 0755, true);
        $storedName = bin2hex(random_bytes(16)) . '.' . strtolower($extension);
        if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $storedName)) return null;
        $statement = Database::connection()->prepare('INSERT INTO attachments (ticket_id,user_id,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)');
        $statement->execute([$ticketId,$userId,$file['name'],$storedName,$file['type'],$file['size']]);
        return (int) Database::connection()->lastInsertId();
    }
}
