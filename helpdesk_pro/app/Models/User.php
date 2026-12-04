<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class User
{
    public static function findByEmail(string $email): ?array
    {
        $statement = Database::connection()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $statement->execute([$email]);
        return $statement->fetch() ?: null;
    }

    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare('SELECT * FROM users WHERE id=?');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public static function all(): array
    {
        return Database::connection()->query('SELECT id,name,email,role,is_active,created_at FROM users ORDER BY name')->fetchAll();
    }

    public static function technicians(): array
    {
        $statement = Database::connection()->prepare("SELECT id,name FROM users WHERE is_active=1 AND role='technician' ORDER BY name");
        $statement->execute();
        return $statement->fetchAll();
    }

    public static function create(string $name, string $email, string $password, string $role): void
    {
        $statement = Database::connection()->prepare('INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)');
        $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
    }

    public static function updateProfile(int $id, string $name, string $email, string $role): bool
    {
        $account = self::find($id);
        if ($account && $account['role'] === 'admin' && $role !== 'admin') {
            $pdo = Database::connection();
            $count = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND is_active=1")->fetchColumn();
            if ((int) $count <= 1) {
                return false;
            }
        }
        $statement = Database::connection()->prepare('UPDATE users SET name=?,email=?,role=? WHERE id=?');
        $statement->execute([$name, $email, $role, $id]);
        return true;
    }

    public static function updatePersonalProfile(int $id, string $name, string $email): bool
    {
        $check = Database::connection()->prepare('SELECT id FROM users WHERE email=? AND id<>?');
        $check->execute([$email, $id]);
        if ($check->fetch()) {
            return false;
        }
        $statement = Database::connection()->prepare('UPDATE users SET name=?,email=? WHERE id=?');
        $statement->execute([$name, $email, $id]);
        return true;
    }

    public static function updatePassword(int $id, string $password): void
    {
        $statement = Database::connection()->prepare('UPDATE users SET password=? WHERE id=?');
        $statement->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public static function changePassword(int $id, string $currentPassword, string $newPassword): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare('SELECT password FROM users WHERE id=? FOR UPDATE');
            $statement->execute([$id]);
            $passwordHash = $statement->fetchColumn();
            if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
                $pdo->rollBack();
                return false;
            }

            $update = $pdo->prepare('UPDATE users SET password=? WHERE id=?');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $id]);
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function setActive(int $id, bool $active): bool
    {
        $pdo = Database::connection();
        if (!$active) {
            $account = self::find($id);
            if ($account && $account['role'] === 'admin') {
                $count = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND is_active=1")->fetchColumn();
                if ((int) $count <= 1) {
                    return false;
                }
            }
        }
        $statement = $pdo->prepare('UPDATE users SET is_active=? WHERE id=?');
        $statement->execute([$active ? 1 : 0, $id]);
        return true;
    }
}
