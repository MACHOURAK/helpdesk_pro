<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\ApprovalRequest;
use App\Models\SecurityEvent;

$pdo = Database::connection();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$employeeId = (int) $pdo->query("SELECT id FROM users WHERE role='employe' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$categoryId = (int) $pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
if (!$adminId || !$employeeId || !$categoryId) {
    throw new RuntimeException('Le test nécessite un administrateur, un employé et une catégorie actifs.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
    echo 'OK - ' . $message . PHP_EOL;
};
$approvalIds = [];
$ticketIds = [];
$ipAddress = sprintf('2001:db8::%x:%x:%x:%x', random_int(1, 65535), random_int(1, 65535), random_int(1, 65535), random_int(1, 65535));

try {
    $baseData = [
        'title' => 'Test approval ' . bin2hex(random_bytes(5)),
        'description' => 'Données temporaires du test d’intégration.',
        'priority' => 'normale',
        'category_id' => $categoryId,
    ];

    $cancelId = ApprovalRequest::create($employeeId, $baseData);
    $approvalIds[] = $cancelId;
    $assert(ApprovalRequest::cancel($cancelId, $employeeId), 'un employé peut annuler sa demande en attente');
    $assert(!ApprovalRequest::cancel($cancelId, $employeeId), 'une demande déjà annulée ne peut pas être annulée à nouveau');
    $assert(ApprovalRequest::find($cancelId, $adminId) === null, 'la demande ne peut pas être lue avec un autre propriétaire');

    $approvedId = ApprovalRequest::create($employeeId, $baseData);
    $approvalIds[] = $approvedId;
    $assert(!ApprovalRequest::decide($approvedId, $employeeId, true), 'un employé ne peut pas approuver une demande');
    $assert(ApprovalRequest::decide($approvedId, $adminId, true), 'un administrateur peut approuver une demande');
    $approvedRequest = ApprovalRequest::find($approvedId);
    $assert(
        $approvedRequest !== null && $approvedRequest['status'] === 'approved' && $approvedRequest['ticket_id'] === null,
        'l’approbation n’entraîne pas automatiquement la création du ticket'
    );
    $approvalNotice = $pdo->prepare(
        "SELECT id FROM notifications WHERE user_id=? AND approval_request_id=? AND type='approval_approved' AND ticket_id IS NULL"
    );
    $approvalNotice->execute([$employeeId, $approvedId]);
    $assert((bool) $approvalNotice->fetchColumn(), 'l’employé reçoit une notification de décision liée à sa demande');
    $assert(!ApprovalRequest::decide($approvedId, $adminId, true), 'une demande approuvée ne peut pas être approuvée une seconde fois');
    $assert(ApprovalRequest::createTicket($approvedId, $employeeId) === false, 'un employé ne peut pas créer le ticket associé');
    $ticketId = ApprovalRequest::createTicket($approvedId, $adminId);
    $assert(is_int($ticketId) && $ticketId > 0, 'un administrateur peut créer le ticket après approbation');
    if (!is_int($ticketId)) {
        throw new RuntimeException('Ticket attendu après approbation.');
    }
    $ticketIds[] = $ticketId;
    $approvedRequest = ApprovalRequest::find($approvedId);
    $assert(
        (int) $approvedRequest['ticket_id'] === $ticketId
        && (int) $approvedRequest['requester_id'] === $employeeId,
        'le ticket créé est associé à la demande et à son propriétaire'
    );
    $ticketNotice = $pdo->prepare(
        "SELECT id FROM notifications WHERE user_id=? AND approval_request_id=? AND ticket_id=? AND type='approval_ticket_created'"
    );
    $ticketNotice->execute([$employeeId, $approvedId, $ticketId]);
    $assert((bool) $ticketNotice->fetchColumn(), 'l’employé reçoit une notification du ticket créé');
    $assert(ApprovalRequest::createTicket($approvedId, $adminId) === false, 'la création répétée du ticket est refusée');

    $rejectedId = ApprovalRequest::create($employeeId, $baseData);
    $approvalIds[] = $rejectedId;
    $assert(!ApprovalRequest::decide($rejectedId, $adminId, false, '   '), 'un rejet sans commentaire est refusé');
    $assert(ApprovalRequest::decide($rejectedId, $adminId, false, 'Demande à compléter.'), 'un rejet avec commentaire est enregistré');
    $history = ApprovalRequest::history($rejectedId);
    $assert(
        end($history)['event_type'] === 'rejected' && end($history)['comment'] === 'Demande à compléter.',
        'le commentaire de rejet est conservé dans l’historique'
    );

    SecurityEvent::record($employeeId, 'login_success', 'info', $ipAddress);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        SecurityEvent::record($employeeId, 'login_failed', 'warning', $ipAddress);
    }
    SecurityEvent::record($employeeId, 'logout', 'info', $ipAddress);
    $eventQuery = $pdo->prepare(
        'SELECT event_type,severity,ip_address FROM security_events WHERE user_id=? AND ip_address=? ORDER BY id'
    );
    $eventQuery->execute([$employeeId, $ipAddress]);
    $events = $eventQuery->fetchAll();
    $eventTypes = array_column($events, 'event_type');
    sort($eventTypes);
    $assert(
        $eventTypes === ['login_failed', 'login_failed', 'login_failed', 'login_failed', 'login_failed', 'login_success', 'logout']
        && count(array_filter($events, static fn(array $event): bool => $event['severity'] === 'warning')) === 5,
        'les événements de connexion sont enregistrés sans données d’identification'
    );
    $feed = SecurityEvent::adminFeed([
        'from' => date('Y-m-d'),
        'to' => date('Y-m-d'),
        'type' => 'login_failed',
        'severity' => 'warning',
        'q' => $ipAddress,
    ]);
    $assert(
        $feed['total'] === 5
        && count($feed['items']) === 5
        && count(array_filter($feed['items'], static fn(array $event): bool => $event['source'] === 'security')) === 5,
        'le journal administrateur filtre les événements par date, type, sévérité et adresse IP'
    );
    $failures = SecurityEvent::repeatedFailures(15, 5);
    $matchingFailures = array_values(array_filter(
        $failures,
        static fn(array $failure): bool => $failure['ip_address'] === $ipAddress
    ));
    $assert(
        count($matchingFailures) === 1 && (int) $matchingFailures[0]['failure_count'] === 5,
        'la détection signale cinq échecs récents sans verrouiller de compte'
    );
} finally {
    foreach ($approvalIds as $approvalId) {
        $pdo->prepare('DELETE FROM notifications WHERE approval_request_id=?')->execute([$approvalId]);
        $pdo->prepare('DELETE FROM activity_log WHERE details IN (?,?)')->execute([
            'Demande #' . $approvalId,
            'Demande #' . $approvalId . ' · Ticket #' . ($ticketIds[0] ?? 0),
        ]);
    }
    foreach ($ticketIds as $ticketId) {
        $pdo->prepare('DELETE FROM tickets WHERE id=?')->execute([$ticketId]);
    }
    foreach ($approvalIds as $approvalId) {
        $pdo->prepare('DELETE FROM approval_requests WHERE id=?')->execute([$approvalId]);
    }
    $pdo->prepare('DELETE FROM security_events WHERE ip_address=?')->execute([$ipAddress]);
}

echo 'Tous les tests MySQL approbation/sécurité sont passés; les données de test ont été supprimées.' . PHP_EOL;
