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
assertDeleteCase(is_string($index) && is_string($ticketModel), 'sources de suppression disponibles');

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
    str_contains($index, "'delete-ticket', 'restore-ticket'")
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
        && !str_contains($ticketModel, 'DELETE FROM tickets'),
    'le modèle utilise une suppression logique sans suppression définitive'
);

echo 'Tous les tests de suppression de tickets sont passés.' . PHP_EOL;
