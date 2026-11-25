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

$hash = password_hash('password', PASSWORD_DEFAULT);
$statement = $pdo->prepare('UPDATE users SET password = ? WHERE email = ?');

$accounts = [
    'admin@helpdesk.local',
    'tech@helpdesk.local',
    'employee@helpdesk.local',
];

foreach ($accounts as $email) {
    $statement->execute([$hash, $email]);
}
echo $hash . PHP_EOL;
