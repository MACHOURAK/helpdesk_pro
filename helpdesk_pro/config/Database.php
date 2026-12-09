<?php
declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            try {
                self::$connection = new PDO($dsn, DB_USER, DB_PASSWORD, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            } catch (PDOException $exception) {
                http_response_code(500);
                exit('Connexion à la base de données impossible.');
            }
        }
        return self::$connection;
    }

    public static function referencingForeignKeys(string $table): array
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $table)) {
            throw new \InvalidArgumentException('Nom de table invalide.');
        }

        $statement = self::connection()->prepare(
            'SELECT k.TABLE_NAME table_name,k.COLUMN_NAME column_name,r.DELETE_RULE delete_rule
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA
              AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
              AND r.TABLE_NAME=k.TABLE_NAME
             WHERE k.CONSTRAINT_SCHEMA=DATABASE()
               AND k.REFERENCED_TABLE_NAME=?
               AND k.REFERENCED_COLUMN_NAME=\'id\'
             ORDER BY k.TABLE_NAME,k.ORDINAL_POSITION'
        );
        $statement->execute([$table]);
        return $statement->fetchAll();
    }

    public static function quoteIdentifier(string $identifier): string
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $identifier)) {
            throw new \InvalidArgumentException('Identifiant SQL invalide.');
        }
        return '`' . $identifier . '`';
    }
}
