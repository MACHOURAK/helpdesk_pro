<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\Attachment;
use App\Models\ApprovalRequest;
use App\Models\Intervention;
use App\Models\Notification;
use App\Models\PhoneCall;
use App\Models\Rating;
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
    Notification::add(
        $users['employee']['id'],
        null,
        'approval_approved',
        'Demande approuvée',
        $approvalId
    );
    Notification::add(
        $users['employee']['id'],
        $ticketResolved,
        'ticket_status',
        'Statut modifié'
    );
    Notification::add(
        $users['employee']['id'],
        $ticketResolved,
        'approval_ticket_created',
        'Ticket créé après approbation',
        $approvalId
    );
    Notification::add(
        $users['employee']['id'],
        $otherEmployeeTicket,
        'ticket_reopened',
        'Notification d’un ticket appartenant à un autre employé'
    );
    Notification::add(
        $users['employee']['id'],
        null,
        'approval_rejected',
        'Notification d’une demande appartenant à un autre employé',
        $approvalId + 999999
    );
    $employeeNotifications = Notification::forEmployee($users['employee']['id']);
    $assert(
        count($employeeNotifications) === 4
        && Notification::employeeCount($users['employee']['id']) === 4
        && Notification::employeeUnreadCount($users['employee']['id']) === 3,
        'la page et le compteur employé incluent les événements pertinents en filtrant tickets et demandes par propriétaire'
    );
    $assert(
        count(Notification::forEmployee($users['employee']['id'], 1, 2)) === 2
        && count(Notification::forEmployee($users['employee']['id'], 2, 2)) === 2,
        'l’historique employé parcourt toutes les notifications pertinentes par pages'
    );
    Notification::markEmployeeRead((int) $employeeNotifications[0]['id'], $users['employee']['id']);
    Notification::markAllEmployeeRead($users['employee']['id']);
    $assert(
        Notification::employeeUnreadCount($users['employee']['id']) === 0,
        'un employé peut marquer les seules notifications accessibles comme lues'
    );

    Notification::add($users['technician_one']['id'], $ticketOpen, 'ticket_available', 'Disponible avant affectation');
    Notification::add($users['technician_two']['id'], $ticketOpen, 'ticket_available', 'Disponible avant affectation');
    Notification::markTicketAvailableReadForTechnicians($ticketOpen);
    $availableUnread = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications
         WHERE ticket_id=? AND type='ticket_available' AND is_read=0"
    );
    $availableUnread->execute([$ticketOpen]);
    $assert((int) $availableUnread->fetchColumn() === 0, 'l’affectation clôt les alertes disponibles des techniciens');
    $activeTechnicianCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM users WHERE role='technician' AND is_active=1"
    )->fetchColumn();
    $assert(
        Notification::notifyAllAvailableTechnicians($ticketOpen, 'Ticket libéré', true) === $activeTechnicianCount,
        'la libération peut notifier de nouveau tous les techniciens actifs'
    );

    Notification::notifyTicketChange(
        $ticketResolved,
        'ticket_priority',
        'Priorité modifiée',
        $users['technician_two']['id']
    );
    $priorityRecipients = $pdo->prepare(
        'SELECT user_id FROM notifications WHERE ticket_id=? AND type=? AND message=?'
    );
    $priorityRecipients->execute([$ticketResolved, 'ticket_priority', 'Priorité modifiée']);
    $priorityRecipientIds = array_map('intval', array_column($priorityRecipients->fetchAll(), 'user_id'));
    $assert(
        in_array($users['employee']['id'], $priorityRecipientIds, true)
        && in_array($users['admin']['id'], $priorityRecipientIds, true)
        && !in_array($users['technician_two']['id'], $priorityRecipientIds, true)
        && !in_array($users['technician_one']['id'], $priorityRecipientIds, true),
        'les changements de ticket avertissent son propriétaire et les administrateurs, sans auto-notification du technicien'
    );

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
    $firstInterventionId = Intervention::create(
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
    $otherTechnicianInterventionId = Intervention::create(
        $users['technician_two'],
        $ticketResolved,
        $fixtureDate . ' 13:00:00',
        'Réparation',
        'Configuration réseau erronée',
        'Configuration corrigée',
        'Connexion rétablie'
    );

    $pdo->prepare('UPDATE tickets SET technician_id=? WHERE id=?')
        ->execute([$users['technician_two']['id'], $ticketOpen]);
    $ticketInterventions = Intervention::forTicket($ticketOpen, $users['technician_one']);
    $assert(count($ticketInterventions) === 2 && $ticketInterventions[0]['occurred_at'] < $ticketInterventions[1]['occurred_at'], 'les interventions sont consultables en ordre chronologique');
    $assert(!array_key_exists('duration_minutes', $ticketInterventions[0]), 'les comptes rendus ne restituent plus de durée de travail');
    $otherTechnicianInterventions = Intervention::forTicket($ticketOpen, $users['technician_two']);
    $assert(
        count($otherTechnicianInterventions) === 2
        && $otherTechnicianInterventions[0]['technician_name'] === 'Test technician_one',
        'un technicien consulte les rapports de ses collègues avec leur auteur identifié après transfert'
    );
    $assert(count(Intervention::allForUser($users['technician_one'])) === 4, 'un technicien voit les rapports de tous les tickets actifs accessibles');
    $assert(count(Intervention::allForUser($users['technician_two'])) === 4, 'un autre technicien voit les mêmes rapports partagés');
    $assert(count(Intervention::allForUser($users['admin'])) === 4, 'un administrateur voit toutes les interventions');
    $assert(Intervention::allForUser($users['employee']) === [], 'un employé ne voit pas le journal interne des interventions');
    $assert(
        Intervention::updateOwn(
            $firstInterventionId,
            $ticketOpen,
            $users['technician_one']['id'],
            $fixtureDate . ' 09:30:00',
            'Contrôle matériel mis à jour',
            'Diagnostic mis à jour',
            'Solution mise à jour',
            'Résultat mis à jour'
        ),
        'l’auteur peut modifier son rapport après transfert du ticket'
    );
    $assert(
        !Intervention::updateOwn(
            $otherTechnicianInterventionId,
            $ticketResolved,
            $users['technician_one']['id'],
            $fixtureDate . ' 14:30:00',
            'Modification interdite',
            'Diagnostic',
            'Solution',
            'Résultat'
        ),
        'un technicien ne peut pas modifier le rapport d’un collègue'
    );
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
    $createCall('Appelant ticket supprimé', 'entrant', 'Ticket supprimé', $ticketDeleted, $users['admin']);
    $createCall('Appel sans ticket technicien 1', 'entrant', 'Demande générale', null, $users['technician_one']);
    $createCall('Appel sans ticket technicien 2', 'sortant', 'Relance générale', null, $users['technician_two']);

    $emptyCallFilters = ['q' => '', 'direction' => '', 'from' => '', 'to' => ''];
    $techOneCalls = PhoneCall::search($users['technician_one'], $emptyCallFilters);
    $adminCalls = PhoneCall::search($users['admin'], $emptyCallFilters);
    $employeeCalls = PhoneCall::search($users['employee'], $emptyCallFilters);
    $techTwoCalls = PhoneCall::search($users['technician_two'], $emptyCallFilters);
    $assert($techOneCalls['total'] === 5, 'le technicien voit les appels de tous les tickets actifs et ses appels sans ticket');
    $assert($techTwoCalls['total'] === 5, 'les techniciens autorisés voient les appels partagés après transfert');
    $assert($adminCalls['total'] === 7, 'l’administrateur voit tous les appels');
    $assert($employeeCalls['total'] === 0, 'un employé ne voit pas le journal téléphonique interne');
    $assert(PhoneCall::forTicket($ticketOpen, $users['employee']) === [], 'un employé ne consulte pas les appels internes de son ticket');
    $assert(count(PhoneCall::forTicket($ticketOpen, $users['technician_two'])) === 1, 'un technicien voit les appels d’un ticket transféré par un collègue');
    $assert(count(PhoneCall::forTicket($ticketUnassignedCall, $users['technician_one'])) === 1, 'un technicien voit les appels d’un ticket non affecté');
    $assert(count(PhoneCall::forTicket($ticketResolved, $users['technician_one'])) === 1, 'un technicien peut consulter les appels d’un ticket accessible');
    $assert(PhoneCall::forTicket($ticketDeleted, $users['technician_one']) === [], 'un technicien ne voit pas les appels d’un ticket supprimé et inaccessible');
    $assert(count(PhoneCall::forTicket($ticketResolved, $users['admin'])) === 1, 'un administrateur consulte les appels d’un ticket');
    $assert(
        PhoneCall::search($users['technician_two'], [
            'q' => 'Demande générale',
            'direction' => '',
            'from' => '',
            'to' => '',
        ])['total'] === 0,
        'un appel sans ticket reste privé à son créateur'
    );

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

    $insertRating = $pdo->prepare(
        'INSERT INTO ticket_ratings (ticket_id,employee_id,technician_id,rating,comment,created_at)
         VALUES (?,?,?,?,?,?)'
    );
    $insertRating->execute([
        $ticketOpen,
        $users['employee']['id'],
        $users['technician_one']['id'],
        4,
        'Évaluation du technicien un',
        $fixtureDate . ' 16:00:00',
    ]);
    $insertRating->execute([
        $ticketResolved,
        $users['employee']['id'],
        $users['technician_two']['id'],
        5,
        'Évaluation du technicien deux',
        $fixtureDate . ' 17:00:00',
    ]);
    $technicianOneRatings = Rating::forTechnician($users['technician_one']['id']);
    $technicianTwoRatings = Rating::forTechnician($users['technician_two']['id']);
    $technicianOneRatingSummary = Rating::averageForTechnician($users['technician_one']['id']);
    $assert(
        count($technicianOneRatings) === 1
        && $technicianOneRatings[0]['comment'] === 'Évaluation du technicien un'
        && count($technicianTwoRatings) === 1
        && $technicianTwoRatings[0]['comment'] === 'Évaluation du technicien deux',
        'chaque technicien ne reçoit que ses propres évaluations'
    );
    $assert(
        (int) $technicianOneRatingSummary['total'] === 1
        && (float) $technicianOneRatingSummary['average'] === 4.0,
        'la moyenne et le nombre d’évaluations reflètent les données du technicien'
    );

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
