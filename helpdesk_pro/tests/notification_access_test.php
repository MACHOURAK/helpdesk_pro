<?php
declare(strict_types=1);

$notificationModel = file_get_contents(__DIR__ . '/../app/Models/Notification.php');
$ticketModel = file_get_contents(__DIR__ . '/../app/Models/Ticket.php');
$index = file_get_contents(__DIR__ . '/../public/index.php');

function assertNotificationCase(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'ÉCHEC - ' . $message . PHP_EOL);
        exit(1);
    }
    echo 'OK - ' . $message . PHP_EOL;
}

assertNotificationCase(
    is_string($notificationModel) && is_string($ticketModel) && is_string($index),
    'sources du système de notifications disponibles'
);
assertNotificationCase(
    str_contains($notificationModel, 'public static function forEmployee')
        && str_contains($notificationModel, 'public static function employeeUnreadCount')
        && str_contains($notificationModel, 'n.user_id=?')
        && str_contains($notificationModel, 'owned_ticket.user_id=?')
        && str_contains($notificationModel, 'owned_request.requester_id=?'),
    'les notifications employé sont limitées à son compte, ses tickets et ses demandes'
);
assertNotificationCase(
    str_contains($notificationModel, "'ticket_resolved','ticket_status','ticket_reopened','ticket_priority','assignment','ticket_transfer','approval_ticket_created'")
        && str_contains($notificationModel, "'approval_approved','approval_rejected'"),
    'les types de notifications employé demandés sont inclus dans le périmètre visible'
);
assertNotificationCase(
    str_contains($notificationModel, 'public static function countForUser')
        && str_contains($notificationModel, 'public static function forUser')
        && str_contains($notificationModel, 'LIMIT \' . $perPage . \' OFFSET \' . $offset'),
    'les listes rôles technicien et administrateur sont paginées et comptées sur le même compte'
);
assertNotificationCase(
    str_contains($notificationModel, 'public static function markEmployeeRead')
        && str_contains($notificationModel, 'public static function markAllEmployeeRead')
        && str_contains($index, 'Notification::markEmployeeRead')
        && str_contains($index, 'Notification::markAllEmployeeRead'),
    'la lecture individuelle et globale conserve le filtrage de propriété employé'
);
assertNotificationCase(
    str_contains($ticketModel, 'Notification::markTicketAvailableReadForTechnicians($id)')
        && str_contains($notificationModel, 'public static function markTicketAvailableReadForTechnicians')
        && str_contains($ticketModel, "'Le ticket #' . \$id . ' est de nouveau disponible.'")
        && str_contains($ticketModel, 'Notification::notifyAllAvailableTechnicians('),
    'prise en charge et libération actualisent les alertes de disponibilité'
);
assertNotificationCase(
    substr_count($ticketModel, 'Notification::notifyTicketChange(') >= 2
        && substr_count($index, 'Notification::notifyTicketChange(') >= 3
        && str_contains($notificationModel, 'public static function notifyTicketChange'),
    'statuts, priorité et transfert émettent des notifications sur les changements'
);
assertNotificationCase(
    str_contains($notificationModel, '(int) $row[\'user_id\'] !== $actorId')
        && str_contains($notificationModel, 'if ((int) $admin[\'id\'] !== $actorId)')
        && str_contains($notificationModel, '(int) $row[\'technician_id\'] !== $actorId'),
    'les notifications de changement excluent l’acteur et ciblent les participants actifs'
);
assertNotificationCase(
    str_contains($index, 'Notification::forEmployee')
        && str_contains($index, 'Notification::forUser')
        && str_contains($index, '$notificationPages > 1')
        && str_contains($index, 'href="?action=notifications&page='),
    'la page historique affiche les notifications lues et non lues avec pagination'
);
assertNotificationCase(
    str_contains($index, 'Notification::employeeUnreadCount')
        && str_contains($index, 'Notification::unreadCount')
        && str_contains($index, 'Notification::employeeCount')
        && str_contains($index, 'Notification::countForUser'),
    'les compteurs portent sur les notifications accessibles à chaque rôle'
);

echo 'Tous les tests statiques de notifications sont passés.' . PHP_EOL;
