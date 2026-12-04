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
        $allowed = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'txt' => 'text/plain',
        ];
        $maxSize = 5 * 1024 * 1024;
        if (
            ($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !isset($file['name'], $file['tmp_name'])
            || !is_string($file['name'])
            || !is_string($file['tmp_name'])
            || strlen($file['name']) > 255
            || !is_uploaded_file($file['tmp_name'])
        ) {
            return null;
        }
        $fileSize = filesize($file['tmp_name']);
        if ($fileSize === false || $fileSize > $maxSize) {
            return null;
        }
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $extension = strtolower($extension);
        if (!isset($allowed[$extension]) || !class_exists(\finfo::class)) {
            return null;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if ($mimeType !== $allowed[$extension]) {
            return null;
        }
        $directory = dirname(__DIR__, 2) . '/private/uploads';
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            return null;
        }
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $storedName)) {
            return null;
        }
        $statement = Database::connection()->prepare('INSERT INTO attachments (ticket_id,user_id,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)');
        $statement->execute([$ticketId,$userId,$file['name'],$storedName,$mimeType,$fileSize]);
        return (int) Database::connection()->lastInsertId();
    }
}
