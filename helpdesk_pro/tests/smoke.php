<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$required = [
    '/app/bootstrap.php',
    '/app/Models/User.php',
    '/app/Models/Ticket.php',
    '/config/Database.php',
    '/database/schema.sql',
    '/public/index.php',
];

foreach ($required as $file) {
    if (!is_file($root . $file)) {
        fwrite(STDERR, "Fichier manquant : $file\n");
        exit(1);
    }
}

$index = file_get_contents($root . '/public/index.php');
$bootstrap = file_get_contents($root . '/app/bootstrap.php');
foreach (['password_verify', 'session_regenerate_id', 'verify_csrf'] as $requiredCode) {
    if (strpos($index . $bootstrap, $requiredCode) === false) {
        fwrite(STDERR, "Protection manquante : $requiredCode\n");
        exit(1);
    }
}

echo "Smoke tests HelpDesk Pro réussis.\n";
