<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASSWORD,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

echo 'DATABASE=' . $pdo->query('SELECT DATABASE()')->fetchColumn() . PHP_EOL;

$statement = $pdo->query(
    "SELECT id, name, email, password, role
     FROM users
     WHERE email IN ('admin@helpdesk.local', 'tech@helpdesk.local', 'employee@helpdesk.local')
     ORDER BY email"
);

$accounts = $statement->fetchAll();
foreach ($accounts as $account) {
    $valid = password_verify('password', $account['password']);
    echo $account['email'] . '|' . $account['role'] . '|' . ($valid ? 'PASSWORD_OK' : 'PASSWORD_FAIL') . PHP_EOL;
}
echo 'COUNT=' . count($accounts) . PHP_EOL;
