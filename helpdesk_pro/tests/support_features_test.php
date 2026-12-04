<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\Attachment;
use App\Models\ApprovalRequest;
use App\Models\Intervention;
use App\Models\Notification;
use App\Models\PhoneCall;
use App\Models\Ticket;

$pdo = Database::connection();
$pdo->beginTransaction();

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'OK - ' . $message . PHP_EOL;
};

try {
    $suffix = bin2hex(random_bytes(6));
    $dateCount = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE DATE(created_at)=?');
    $fixtureDate = new DateTimeImmutable('2000-01-01');
    while (true) {
        $dateCount->execute([$fixtureDate->format('Y-m-d')]);
        $currentDayCount = (int) $dateCount->fetchColumn();
        $dateCount->execute([$fixtureDate->modify('+1 day')->format('Y-m-d')]);
        $nextDayCount = (int) $dateCount->fetchColumn();
        if ($currentDayCount === 0 && $nextDayCount === 0) {
            break;
        }
        $fixtureDate = $fixtureDate->modify('+2 days');
    }
    $fixtureDate = $fixtureDate->format('Y-m-d');

    $insertUser = $pdo->prepare('INSERT INTO users (name,email,password,role,is_active) VALUES (?,?,?,?,1)');
    $users = [];
    foreach ([
        'admin' => 'admin',
        'technician_one' => 'technician',
        'technician_two' => 'technician',
        'employee' => 'employe',
        'other_employee' => 'employe',
    ] as $key => $role) {
        $insertUser->execute([
            'Test ' . $key,
            $key . '-' . $suffix . '@helpdesk-test.local',
            password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
            $role,
        ]);
        $users[$key] = ['id' => (int) $pdo->lastInsertId(), 'role' => $role];
    }

    $insertCategory = $pdo->prepare('INSERT INTO categories (name,description) VALUES (?,?)');
    $insertCategory->execute(['Test ' . $suffix, 'Temporary transaction fixture']);
    $categoryId = (int) $pdo->lastInsertId();

    $insertTicket = $pdo->prepare(
        'INSERT INTO tickets (title,description,priority,status,user_id,technician_id,category_id,created_at)
         VALUES (?,?,?,?,?,?,?,?)'
    );
    $createTicket = static function (string $title, string $status, ?int $technicianId, string $priority = 'normale') use (
        $insertTicket,
        $pdo,
        $users,
        $categoryId,
        $fixtureDate
    ): int {
        $insertTicket->execute([
            $title,
            'Temporary transaction fixture',
            $priority,
            $status,
            $users['employee']['id'],
            $technicianId,
            $categoryId,
            $fixtureDate . ' 10:00:00',
        ]);
        return (int) $pdo->lastInsertId();
    };

    $ticketOpen = $createTicket('Fixture open', 'ouvert', $users['technician_one']['id'], 'urgente');
    $ticketWaiting = $createTicket('Fixture waiting', 'en_attente', null);
    $ticketResolved = $createTicket('Fixture resolved', 'resolu', $users['technician_two']['id']);
    $ticketCancelled = $createTicket('Fixture cancelled', 'annule', $users['technician_one']['id']);
    $ticketDeleted = $createTicket('Fixture deleted', 'resolu', $users['technician_one']['id']);
    $pdo->prepare('UPDATE tickets SET deleted_at=NOW() WHERE id=?')->execute([$ticketDeleted]);
    $insertTicket->execute([
        'Other employee private ticket',
        'Private fixture',
        'normale',
        'ouvert',
        $users['other_employee']['id'],
        null,
        $categoryId,
        (new DateTimeImmutable($fixtureDate))->modify('-10 days')->format('Y-m-d') . ' 10:00:00',
    ]);
    $otherEmployeeTicket = (int) $pdo->lastInsertId();

    $insertHistory = $pdo->prepare(
        'INSERT INTO ticket_history (ticket_id,user_id,old_status,new_status,action) VALUES (?,?,?,?,?)'
    );
    $insertHistory->execute([$ticketOpen, $users['technician_one']['id'], 'ouvert', 'en_cours', 'Modification du statut']);
    $insertComment = $pdo->prepare(
        'INSERT INTO comments (ticket_id,user_id,content,is_internal) VALUES (?,?,?,?)'
    );
    $insertComment->execute([$ticketOpen, $users['technician_one']['id'], 'Réponse visible', 0]);
    $insertComment->execute([$ticketOpen, $users['technician_one']['id'], 'Note interne privée', 1]);

    $employeeTicketFilters = [
        'q' => '',
        'status' => '',
        'priority' => '',
        'category_id' => '',
        'technician_id' => '',
    ];
    $employeeTickets = Ticket::search($users['employee'], $employeeTicketFilters, 1, 'created_asc');
    $assert(
        $employeeTickets['total'] === 4
        && count(array_filter(
            $employeeTickets['items'],
            static fn(array $ticket): bool => (int) $ticket['user_id'] !== $users['employee']['id']
        )) === 0,
        'la liste et les statistiques des tickets restent limitées à l’employé connecté'
    );
    $technicianTickets = Ticket::search($users['technician_one'], $employeeTicketFilters, 1, 'created_asc');
    $technicianAssignedTickets = Ticket::search($users['technician_one'], $employeeTicketFilters, 1, 'created_asc', true);
    $assert(
        $technicianTickets['total'] > $technicianAssignedTickets['total']
        && count(array_filter(
            $technicianAssignedTickets['items'],
            static fn(array $ticket): bool => (int) ($ticket['technician_id'] ?? 0) !== $users['technician_one']['id']
        )) === 0,
        'Tous les tickets reste global et Mes tickets limite les résultats au technicien connecté'
    );
    $assert(
        Ticket::find($otherEmployeeTicket, $users['employee']) === null,
        'un employé ne peut pas ouvrir le ticket privé d’un autre employé'
    );
    $technicianDashboard = Ticket::technicianDashboardStats($users['technician_one']['id']);
    $assert(
        $technicianDashboard['assigned'] === 2
        && $technicianDashboard['to_process'] === 1,
        'les cartes du tableau de bord comptent uniquement les tickets assignés au technicien'
    );
    $assert(
        Ticket::find($ticketResolved, $users['technician_one']) !== null
        && Ticket::find($ticketWaiting, $users['technician_one']) !== null,
        'un technicien peut consulter tous les tickets, y compris ceux non assignés ou affectés à un collègue'
    );
    $technicianSearch = Ticket::search(
        $users['technician_one'],
        [...$employeeTicketFilters, 'category_id' => (string) $categoryId],
        1,
        'created_asc'
    );
    $assert(
        $technicianSearch['total'] === 5,
        'la recherche technicien liste les tickets de tous les demandeurs et toutes les affectations'
    );
    $adminAssignedTicket = $createTicket('Fixture admin-assigned', 'ouvert', $users['admin']['id']);
    $outsideFixtureDate = (new DateTimeImmutable($fixtureDate))->modify('+20 days')->format('Y-m-d');
    $pdo->prepare('UPDATE tickets SET created_at=? WHERE id=?')->execute([$outsideFixtureDate . ' 10:00:00', $adminAssignedTicket]);
    $adminAssignedTickets = Ticket::search($users['admin'], $employeeTicketFilters, 1, 'created_asc', true);
    $assert(
        $adminAssignedTickets['total'] === 1
        && (int) $adminAssignedTickets['items'][0]['id'] === $adminAssignedTicket,
        'Mes tickets admin utilise l’identifiant connecté, sans prendre un identifiant URL'
    );
    $assignedComments = Ticket::commentsForUser($ticketOpen, $users['technician_one']);
    $unassignedTechnicianComments = Ticket::commentsForUser($ticketOpen, $users['technician_two']);
    $employeeTicketComments = Ticket::commentsForUser($ticketOpen, $users['employee']);
    $assert(
        count($assignedComments) === 2
        && count($unassignedTechnicianComments) === 1
        && count($employeeTicketComments) === 1,
        'les notes internes sont visibles uniquement par l’administrateur ou le technicien actuellement affecté'
    );
    $technicianPriorities = Ticket::technicianPriorities($users['technician_one']['id']);
    $priorityTicketIds = array_map('intval', array_column($technicianPriorities, 'id'));
    $assert(
        in_array($ticketOpen, $priorityTicketIds, true)
        && in_array($ticketWaiting, $priorityTicketIds, true)
        && !in_array($ticketResolved, $priorityTicketIds, true),
        'les priorités incluent les tickets assignés et non assignés, jamais ceux d’un autre technicien'
    );
    $employeeActivity = Ticket::recentActivityForEmployee($users['employee']['id']);
    $assert(
        count(array_filter(
            $employeeActivity,
            static fn(array $activity): bool => (int) $activity['ticket_id'] === $otherEmployeeTicket
        )) === 0
        && count(array_filter(
            $employeeActivity,
            static fn(array $activity): bool => $activity['activity_type'] === 'reply'
                && $activity['details'] === 'Réponse de Test technician_one'
        )) === 1
        && count(array_filter(
            $employeeActivity,
            static fn(array $activity): bool => str_contains($activity['details'], 'Note interne privée')
        )) === 0,
        'le tableau de bord affiche les réponses publiques et exclut les activités des autres employés et les notes internes'
    );
    Notification::add($users['employee']['id'], $ticketResolved, 'ticket_resolved', 'Résolution de test');
    Notification::add($users['employee']['id'], $ticketResolved, 'comment', 'Réponse de test');
    Notification::add($users['employee']['id'], $otherEmployeeTicket, 'ticket_resolved', 'Notification de mauvais propriétaire');
    $employeeResolutionNotifications = Notification::employeeResolutionNotifications($users['employee']['id']);
    $assert(
        count($employeeResolutionNotifications) === 1
        && (int) $employeeResolutionNotifications[0]['ticket_id'] === $ticketResolved
        && Notification::employeeResolutionUnreadCount($users['employee']['id']) === 1,
        'les notifications employé ne contiennent que les résolutions de ses propres tickets'
    );
    Notification::markEmployeeResolutionRead((int) $employeeResolutionNotifications[0]['id'], $users['employee']['id']);
    $assert(
        Notification::employeeResolutionUnreadCount($users['employee']['id']) === 0,
        'un employé peut marquer comme lue uniquement une notification de résolution personnelle'
    );
    $insertApproval = $pdo->prepare(
        'INSERT INTO approval_requests (requester_id,title,description,priority,category_id,status)
         VALUES (?,?,?,?,?,?)'
    );
    $insertApproval->execute([
        $users['employee']['id'],
        'Demande de test refusée',
        'Description de test',
        'normale',
        $categoryId,
        'rejected',
    ]);
    $approvalId = (int) $pdo->lastInsertId();
    $insertApprovalHistory = $pdo->prepare(
        'INSERT INTO approval_request_history (approval_request_id,user_id,event_type,comment)
         VALUES (?,?,?,?)'
    );
    $insertApprovalHistory->execute([
        $approvalId,
        $users['admin']['id'],
        'rejected',
        'Justification administrative confidentielle',
    ]);
    $requesterApprovalHistory = ApprovalRequest::requesterHistory($approvalId, $users['employee']['id']);
    $assert(
        count($requesterApprovalHistory) === 1
        && !array_key_exists('comment', $requesterApprovalHistory[0])
        && ApprovalRequest::requesterHistory($approvalId, $users['other_employee']['id']) === [],
        'l’historique employé des demandes exclut les commentaires de décision et reste limité au demandeur'
    );
    $assert(
        Attachment::add($ticketOpen, $users['employee']['id'], [
            'error' => UPLOAD_ERR_OK,
            'name' => 'fake.pdf',
            'tmp_name' => '/etc/passwd',
        ]) === null,
        'une pièce jointe ne peut pas être forgée à partir d’un chemin local'
    );

    $stats = Ticket::stats($users['admin'], $fixtureDate, $fixtureDate);
    $assert($stats['total'] === 4, 'les statistiques excluent les tickets supprimés logiquement');
    $assert($stats['ouvert'] === 1 && $stats['en_attente'] === 1 && $stats['resolu'] === 1, 'les statuts existants sont comptés');
    $assert($stats['annule'] === 1 && $stats['resolution_rate'] === 25.0, 'les tickets annulés sont séparés et exclus du taux de résolution');
    $emptyDate = (new DateTimeImmutable($fixtureDate))->modify('+1 day')->format('Y-m-d');
    $emptyStats = Ticket::stats($users['admin'], $emptyDate, $emptyDate);
    $assert($emptyStats['resolution_rate'] === 0, 'le taux de résolution reste à zéro sans tickets');

    $dailyStats = Ticket::dailyStats($users['admin'], $fixtureDate, $fixtureDate);
    $assert(count($dailyStats) === 1 && (int) $dailyStats[0]['total'] === 4, 'la série quotidienne respecte la période');

    $technicianStats = Ticket::technicianStats($fixtureDate, $fixtureDate);
    $technicianOneStats = array_values(array_filter(
        $technicianStats,
        static fn(array $row): bool => (int) $row['id'] === $users['technician_one']['id']
    ));
    $assert(
        count($technicianOneStats) === 1
        && (int) $technicianOneStats[0]['total'] === 2
        && (int) $technicianOneStats[0]['annule'] === 1
        && (float) $technicianOneStats[0]['resolution_rate'] === 0.0,
        'les statistiques technicien séparent les tickets annulés des tickets résolus'
    );

    $pdo->prepare('UPDATE tickets SET technician_id=? WHERE id=?')
        ->execute([$users['technician_one']['id'], $ticketWaiting]);
    Intervention::create(
        $users['technician_one'],
        $ticketOpen,
        $fixtureDate . ' 09:00:00',
        'Contrôle matériel',
        'Disque presque saturé',
        'Nettoyage des fichiers temporaires',
        'Démarrage amélioré'
    );
    Intervention::create(
        $users['technician_one'],
        $ticketOpen,
        $fixtureDate . ' 11:00:00',
        'Vérification après intervention',
        'Aucun nouveau défaut',
        'Aucun changement requis',
        'Fonctionnement normal'
    );
    Intervention::create(
        $users['technician_one'],
        $ticketWaiting,
        $fixtureDate . ' 12:00:00',
        'Diagnostic initial',
        'Besoin de validation utilisateur',
        'Attente de retour',
        'Ticket laissé en attente'
    );
    Intervention::create(
        $users['technician_two'],
        $ticketResolved,
        $fixtureDate . ' 13:00:00',
        'Réparation',
        'Configuration réseau erronée',
        'Configuration corrigée',
        'Connexion rétablie'
    );

    $ticketInterventions = Intervention::forTicket($ticketOpen, $users['technician_one']);
    $assert(count($ticketInterventions) === 2 && $ticketInterventions[0]['occurred_at'] < $ticketInterventions[1]['occurred_at'], 'les interventions sont consultables en ordre chronologique');
    $assert(!array_key_exists('duration_minutes', $ticketInterventions[0]), 'les comptes rendus ne restituent plus de durée de travail');
    $assert(count(Intervention::allForUser($users['technician_one'])) === 3, 'un technicien voit ses propres comptes rendus, même si le ticket était libre lors de sa création');
    $assert(count(Intervention::allForUser($users['admin'])) === 4, 'un administrateur voit toutes les interventions');
    $assert(Intervention::allForUser($users['employee']) === [], 'un employé ne voit pas le journal interne des interventions');
    $technicianInterventionStats = Intervention::technicianStats(
        $users['technician_one']['id'],
        $fixtureDate,
        $fixtureDate
    );
    $assert($technicianInterventionStats['count'] === 3, 'les statistiques d’intervention sont isolées par technicien et période');
    $employeeInterventionDenied = false;
    try {
        Intervention::create(
            $users['employee'],
            $ticketOpen,
            $fixtureDate . ' 14:00:00',
            'Tentative employé',
            'Diagnostic',
            'Solution',
            'Résultat'
        );
    } catch (DomainException) {
        $employeeInterventionDenied = true;
    }
    $assert($employeeInterventionDenied, 'un employé ne peut pas ajouter une intervention');

    $interventionDenied = false;
    try {
        Intervention::create(
            $users['technician_one'],
            $ticketResolved,
            $fixtureDate . ' 14:00:00',
            'Tentative non autorisée',
            'Diagnostic',
            'Solution',
            'Résultat'
        );
    } catch (DomainException) {
        $interventionDenied = true;
    }
    $assert($interventionDenied, 'un technicien ne peut pas ajouter une intervention à un ticket non autorisé');

    $createCall = static function (
        string $caller,
        string $direction,
        string $reason,
        ?int $ticketId,
        array $user
    ) use ($fixtureDate): int {
        return PhoneCall::create(
            $caller,
            null,
            $direction,
            $fixtureDate . ' 15:00:00',
            5,
            $reason,
            'Résumé de test',
            'Résultat de test',
            $ticketId,
            $user
        );
    };

    $ticketUnassignedCall = $createTicket('Fixture unassigned call ticket', 'ouvert', null);
    $createCall('Appelant ticket A', 'entrant', 'VPN ticket A', $ticketOpen, $users['admin']);
    $createCall('Appelant ticket non attribué', 'sortant', 'Suivi ticket en attente', $ticketWaiting, $users['admin']);
    $createCall('Appelant ticket disponible', 'entrant', 'Suivi ticket disponible', $ticketUnassignedCall, $users['admin']);
    $createCall('Appelant ticket B', 'entrant', 'Réseau ticket B', $ticketResolved, $users['admin']);
    $createCall('Appel sans ticket technicien 1', 'entrant', 'Demande générale', null, $users['technician_one']);
    $createCall('Appel sans ticket technicien 2', 'sortant', 'Relance générale', null, $users['technician_two']);

    $emptyCallFilters = ['q' => '', 'direction' => '', 'from' => '', 'to' => ''];
    $techOneCalls = PhoneCall::search($users['technician_one'], $emptyCallFilters);
    $adminCalls = PhoneCall::search($users['admin'], $emptyCallFilters);
    $employeeCalls = PhoneCall::search($users['employee'], $emptyCallFilters);
    $assert($techOneCalls['total'] === 3, 'le technicien voit les appels liés à ses tickets affectés et ses appels sans ticket');
    $assert($adminCalls['total'] === 6, 'l’administrateur voit tous les appels');
    $assert($employeeCalls['total'] === 0, 'un employé ne voit pas le journal téléphonique interne');
    $assert(PhoneCall::forTicket($ticketOpen, $users['employee']) === [], 'un employé ne consulte pas les appels internes de son ticket');
    $assert(PhoneCall::forTicket($ticketOpen, $users['technician_two']) === [], 'un technicien ne consulte pas les appels d’un ticket affecté à un collègue');
    $assert(PhoneCall::forTicket($ticketUnassignedCall, $users['technician_one']) === [], 'un technicien ne consulte pas les appels d’un ticket non affecté');
    $assert(PhoneCall::forTicket($ticketResolved, $users['technician_one']) === [], 'un technicien ne consulte pas les appels d’un ticket non autorisé');
    $assert(count(PhoneCall::forTicket($ticketResolved, $users['admin'])) === 1, 'un administrateur consulte les appels d’un ticket');

    $filteredCalls = PhoneCall::search($users['technician_one'], [
        'q' => 'VPN',
        'direction' => 'entrant',
        'from' => $fixtureDate,
        'to' => $fixtureDate,
    ]);
    $assert($filteredCalls['total'] === 1, 'la recherche filtre les appels par texte, type et dates');
    $ticketCalls = PhoneCall::search($users['technician_one'], [
        'q' => '',
        'direction' => '',
        'from' => '',
        'to' => '',
        'ticket_id' => (string) $ticketOpen,
    ]);
    $assert($ticketCalls['total'] === 1, 'le journal des appels filtre par numéro de ticket');

    $insertHistory->execute([
        $ticketOpen,
        $users['technician_one']['id'],
        'en_cours',
        'resolu',
        'Résolution enregistrée',
    ]);
    $historyId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE ticket_history SET created_at=? WHERE id=?')
        ->execute([$fixtureDate . ' 12:00:00', $historyId]);
    $technicianTicketStats = Ticket::technicianPersonalStats(
        $users['technician_one']['id'],
        $fixtureDate,
        $fixtureDate
    );
    $assert(
        $technicianTicketStats['treated'] === 1
        && $technicianTicketStats['resolved'] === 1
        && $technicianTicketStats['average_resolution_seconds'] === 7200,
        'les statistiques personnelles mesurent les actions et délais de résolution du technicien'
    );
    $technicianDailyStats = Ticket::technicianDailyStats(
        $users['technician_one']['id'],
        $fixtureDate,
        $fixtureDate
    );
    $assert(
        count($technicianDailyStats) === 1
        && (int) $technicianDailyStats[0]['tickets'] === 1
        && (int) $technicianDailyStats[0]['resolved'] === 1,
        'l’évolution quotidienne est calculée selon l’activité réelle du technicien'
    );
    $employeeCallDenied = false;
    try {
        $createCall('Appel non autorisé', 'entrant', 'Tentative', null, $users['employee']);
    } catch (DomainException) {
        $employeeCallDenied = true;
    }
    $assert($employeeCallDenied, 'un employé ne peut pas enregistrer un appel');

    $callDenied = false;
    try {
        $createCall('Appel non autorisé', 'entrant', 'Tentative', $ticketResolved, $users['technician_one']);
    } catch (DomainException) {
        $callDenied = true;
    }
    $assert($callDenied, 'un technicien ne peut pas associer un appel à un ticket non autorisé');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
