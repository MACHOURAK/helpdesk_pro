<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

function assertDeleteCase(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'ÉCHEC - ' . $message . PHP_EOL);
        exit(1);
    }
    echo 'OK - ' . $message . PHP_EOL;
}

$index = file_get_contents(__DIR__ . '/../public/index.php');
$ticketModel = file_get_contents(__DIR__ . '/../app/Models/Ticket.php');
$userModel = file_get_contents(__DIR__ . '/../app/Models/User.php');
$database = file_get_contents(__DIR__ . '/../config/Database.php');
$bootstrap = file_get_contents(__DIR__ . '/../app/bootstrap.php');
assertDeleteCase(
    is_string($index) && is_string($ticketModel) && is_string($userModel)
        && is_string($database) && is_string($bootstrap),
    'sources de suppression disponibles'
);

$handlerStart = strpos($index, "if (\$action === 'delete-ticket') {");
$handlerEnd = strpos($index, "if (\$action === 'restore-ticket'", $handlerStart ?: 0);
$handler = $handlerStart !== false && $handlerEnd !== false
    ? substr($index, $handlerStart, $handlerEnd - $handlerStart)
    : '';
assertDeleteCase(
    str_contains($handler, "\$_SERVER['REQUEST_METHOD'] !== 'POST'")
        && str_contains($handler, "\$user['role'] !== 'admin'")
        && str_contains($handler, 'verify_csrf()'),
    'la suppression est réservée à l’administrateur, en POST avec CSRF'
);
assertDeleteCase(
    str_contains($handler, 'FILTER_VALIDATE_INT')
        && str_contains($handler, '$ticketId < 1')
        && str_contains($handler, '$ticketId > 4294967295')
        && str_contains($handler, 'Ticket::softDelete($ticketId)'),
    'l’identifiant est validé avant la suppression logique'
);
assertDeleteCase(
    str_contains($index, "'delete-ticket', 'permanently-delete-ticket', 'restore-ticket'")
        && str_contains($index, "\$user['role'] !== 'admin'"),
    'techniciens et employés sont bloqués par la garde serveur admin-only'
);
assertDeleteCase(
    substr_count($index, 'name="action" value="delete-ticket"') === 2
        && substr_count($index, "if(\$user['role']==='admin')") >= 2
        && str_contains($index, "confirm('Placer ce ticket dans la corbeille ?"),
    'les actions en liste et détail sont affichées aux administrateurs avec confirmation'
);
assertDeleteCase(
    str_contains($ticketModel, 'UPDATE tickets SET deleted_at=NOW()')
        && str_contains($ticketModel, 'DELETE FROM tickets WHERE id=? AND deleted_at IS NOT NULL'),
    'la suppression logique existante et la suppression définitive limitée à la corbeille coexistent'
);

$permanentTicketStart = strpos($index, "if (\$action === 'permanently-delete-ticket') {");
$permanentTicketEnd = strpos($index, "if (\$action === 'restore-ticket'", $permanentTicketStart ?: 0);
$permanentTicketHandler = $permanentTicketStart !== false && $permanentTicketEnd !== false
    ? substr($index, $permanentTicketStart, $permanentTicketEnd - $permanentTicketStart)
    : '';
assertDeleteCase(
    str_contains($permanentTicketHandler, "\$_SERVER['REQUEST_METHOD'] !== 'POST'")
        && str_contains($permanentTicketHandler, "\$user['role'] !== 'admin'")
        && str_contains($permanentTicketHandler, 'verify_csrf()')
        && str_contains($permanentTicketHandler, 'FILTER_VALIDATE_INT')
        && str_contains($permanentTicketHandler, 'Ticket::permanentlyDelete($ticketId)')
        && str_contains($index, "'permanently-delete-ticket'"),
    'la suppression définitive du ticket est réservée à l’admin, validée et protégée'
);
assertDeleteCase(
    str_contains($ticketModel, 'deleted_at IS NOT NULL FOR UPDATE')
        && str_contains($ticketModel, 'Database::referencingForeignKeys(\'tickets\')')
        && str_contains($ticketModel, 'rename($sourcePath, $stagedPath)')
        && str_contains($ticketModel, 'unlink($file[\'staged\'])')
        && str_contains($ticketModel, '$pdo->rollBack()')
        && str_contains($index, "confirm('Supprimer définitivement ce ticket"),
    'la suppression traite les dépendances, les fichiers privés et demande confirmation'
);

$permanentUserStart = strpos($index, "if (\$action === 'delete-user') {");
$permanentUserEnd = strpos($index, "if (\$action === 'update-user'", $permanentUserStart ?: 0);
$permanentUserHandler = $permanentUserStart !== false && $permanentUserEnd !== false
    ? substr($index, $permanentUserStart, $permanentUserEnd - $permanentUserStart)
    : '';
assertDeleteCase(
    str_contains($permanentUserHandler, "\$_SERVER['REQUEST_METHOD'] !== 'POST'")
        && str_contains($permanentUserHandler, "\$user['role'] !== 'admin'")
        && str_contains($permanentUserHandler, 'verify_csrf()')
        && str_contains($permanentUserHandler, 'FILTER_VALIDATE_INT')
        && str_contains($permanentUserHandler, 'User::permanentlyDelete($userId'),
    'la suppression du compte est réservée à l’admin, validée et protégée'
);
assertDeleteCase(
    str_contains($userModel, '$id === $currentAdminId')
        && str_contains($userModel, 'last_active_admin')
        && str_contains($userModel, 'has_dependencies')
        && str_contains($userModel, 'Database::referencingForeignKeys(\'users\')')
        && str_contains($userModel, '$pdo->beginTransaction()')
        && str_contains($userModel, '$pdo->commit()')
        && str_contains($userModel, "strtoupper(\$foreignKey['delete_rule']) !== 'SET NULL'")
        && str_contains($index, "confirm('Supprimer définitivement ce compte"),
    'la suppression du compte protège la session courante, le dernier admin et les données liées'
);
assertDeleteCase(
    str_contains($database, 'information_schema.KEY_COLUMN_USAGE')
        && str_contains($database, 'information_schema.REFERENTIAL_CONSTRAINTS')
        && str_contains($database, 'quoteIdentifier'),
    'les dépendances sont inspectées depuis les clés étrangères réelles et les identifiants sont cités sûrement'
);

echo 'Tous les tests de suppression administrateur sont passés.' . PHP_EOL;
