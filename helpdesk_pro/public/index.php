<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Attachment;
use App\Models\Notification;
use App\Models\Activity;
use App\Models\Rating;
use App\Models\Knowledge;
use App\Models\Intervention;
use App\Models\PhoneCall;
use App\Models\Asset;
use App\Models\ApprovalRequest;
use App\Models\SecurityEvent;
use App\Models\TechnicianMessage;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($_POST as $value) {
        if (!is_string($value)) {
            http_response_code(400);
            exit('Données de formulaire invalides.');
        }
    }
    if (!isset($_POST['action']) || $_POST['action'] === '') {
        http_response_code(400);
        exit('Action de formulaire manquante.');
    }
}
$action = $_POST['action'] ?? $_GET['action'] ?? (current_user() ? 'dashboard' : 'login');
if (!is_string($action)) {
    http_response_code(400);
    exit('Action invalide.');
}
if (in_array($action, ['work-time', 'work-time-history'], true)) {
    http_response_code(404);
    exit('Fonctionnalité indisponible.');
}
$user = current_user();
if ($user) {
    $sessionAccount = User::find((int) $user['id']);
    if (
        !$sessionAccount
        || !(bool) $sessionAccount['is_active']
        || !in_array($sessionAccount['role'], ['admin', 'technician', 'employe'], true)
    ) {
        $_SESSION = [];
        session_destroy();
        redirect('?action=login');
    }
    $user = [
        'id' => (int) $sessionAccount['id'],
        'name' => $sessionAccount['name'],
        'role' => $sessionAccount['role'],
    ];
    $_SESSION['user'] = $user;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !valid_post_payload($action)) {
    http_response_code(400);
    exit('Données de formulaire manquantes ou invalides.');
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $account = User::findByEmail(trim($_POST['email'] ?? ''));
    if ($account && password_verify($_POST['password'] ?? '', $account['password'])) {
        SecurityEvent::record(
            (int) $account['id'],
            'login_success',
            'info',
            is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null
        );
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $account['id'], 'name' => $account['name'], 'role' => $account['role']];
        redirect('?action=dashboard');
    }
    SecurityEvent::record(
        $account ? (int) $account['id'] : null,
        'login_failed',
        'warning',
        is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null
    );
    flash('danger', 'Identifiants incorrects.');
    redirect('?action=login');
}
if ($action === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect($user ? '?action=dashboard' : '?action=login');
    }
    verify_csrf();
    if ($user) {
        SecurityEvent::record(
            (int) $user['id'],
            'logout',
            'info',
            is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null
        );
    }
    $_SESSION = [];
    session_destroy();
    redirect('?action=login');
}
if (!$user) {
    if ($action === 'download') {
        redirect('?action=login');
    }
    $action = 'login';
}
if ($user) {
    $adminOnlyActions = [
        'trash', 'users', 'categories', 'sla', 'activity', 'performance', 'settings', 'export',
        'team', 'reports',
        'assets', 'asset', 'asset-create', 'asset-update', 'asset-archive', 'asset-ticket-link',
        'assign', 'create-user', 'update-user', 'toggle-user', 'create-category', 'edit-category',
        'delete-category', 'admin-edit-ticket', 'delete-ticket', 'restore-ticket',
        'knowledge-save', 'knowledge-toggle', 'sla-save',
        'approval-requests', 'approval-approve', 'approval-reject', 'approval-create-ticket', 'security',
    ];
    if (in_array($action, $adminOnlyActions, true) && $user['role'] !== 'admin') {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if (in_array($action, [
        'intervention-save', 'intervention-update', 'take-ticket', 'release-ticket', 'transfer-ticket',
        'technician-stats', 'technician-ratings', 'technician-assets', 'technician-asset',
        'asset-report', 'messaging', 'message-send',
    ], true) && $user['role'] !== 'technician') {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'my-tickets' && !in_array($user['role'], ['technician', 'admin'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'interventions' && !in_array($user['role'], ['technician', 'admin'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if (in_array($action, ['phone-calls', 'phone-call-create'], true) && !in_array($user['role'], ['technician', 'admin'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($user['role'] === 'employe' && in_array($action, [
        'knowledge', 'employee-search', 'edit-ticket', 'employee-status', 'upload',
    ], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'my-assets' && $user['role'] !== 'employe') {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'profile-password' && !in_array($user['role'], ['employe', 'technician'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'employee-search' && $user['role'] !== 'employe') {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'approvals' && $user['role'] !== 'employe') {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($action === 'approval-request' && !in_array($user['role'], ['employe', 'admin'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if (in_array($action, ['approval-create', 'approval-cancel'], true) && $user['role'] !== 'employe') {
        http_response_code(403);
        exit('Accès refusé.');
    }
}
if ($action === 'approval-create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $additionalDetails = trim($_POST['additional_details'] ?? '');
    if ($additionalDetails !== '') {
        $description .= "\n\nAutres précisions :\n" . $additionalDetails;
    }
    $categoryId = (int) $_POST['category_id'];
    if (
        strlen($title) > 180
        || strlen($description) > 10000
        || !Category::find($categoryId)
    ) {
        flash('danger', 'La demande contient des informations invalides.');
        redirect('?action=approvals');
    }
    $id = ApprovalRequest::create((int) $user['id'], [
        'title' => $title,
        'description' => $description,
        'priority' => $_POST['priority'],
        'category_id' => $categoryId,
    ]);
    flash('success', 'Votre demande a été envoyée pour approbation.');
    redirect('?action=approval-request&id=' . $id);
}
if ($action === 'approval-cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $cancelled = ApprovalRequest::cancel((int) $_POST['id'], (int) $user['id']);
    flash($cancelled ? 'success' : 'warning', $cancelled
        ? 'Votre demande a été annulée.'
        : 'Cette demande ne peut plus être annulée.');
    redirect('?action=approvals');
}
if (in_array($action, ['approval-approve', 'approval-reject'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $approve = $action === 'approval-approve';
    $result = ApprovalRequest::decide(
        (int) $_POST['id'],
        (int) $user['id'],
        $approve,
        $approve ? null : trim($_POST['comment'])
    );
    if (!$result) {
        flash('warning', 'Cette demande a déjà été traitée ou ne peut plus être modifiée.');
    } else {
        flash('success', $approve
            ? 'Demande approuvée. Vous pouvez maintenant créer le ticket associé.'
            : 'Demande rejetée et décision enregistrée.');
    }
    redirect('?action=approval-request&id=' . (int) $_POST['id']);
}
if ($action === 'approval-create-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $ticketId = ApprovalRequest::createTicket((int) $_POST['id'], (int) $user['id']);
    flash($ticketId === false ? 'warning' : 'success', $ticketId === false
        ? 'Cette demande ne peut pas produire un nouveau ticket.'
        : 'Ticket #' . $ticketId . ' créé à partir de la demande.');
    redirect('?action=approval-request&id=' . (int) $_POST['id']);
}
if ($action === 'create-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $additionalDetails = trim($_POST['additional_details'] ?? '');
    $equipmentType = $_POST['equipment_type'] ?? 'none';
    $equipmentTypes = ['none', ...array_keys(Asset::categories())];
    if (!in_array($equipmentType, $equipmentTypes, true)) {
        http_response_code(400);
        exit('Type de matériel invalide.');
    }
    if ($equipmentType !== 'none') {
        $description .= "\n\nMatériel concerné : " . Asset::categories()[$equipmentType];
    }
    if ($additionalDetails !== '') {
        $description .= "\n\nAutres précisions :\n" . $additionalDetails;
    }
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
    if (
        $title === ''
        || strlen($title) > 180
        || $description === ''
        || strlen($description) > 10000
        || strlen($additionalDetails) > 5000
        || $categoryId === false
        || $categoryId < 1
        || !Category::find($categoryId)
    ) {
        flash('danger', 'Tous les champs obligatoires doivent être valides.');
    } else {
        $id = Ticket::create(['title' => $title, 'description' => $description, 'priority' => 'normale', 'user_id' => $user['id'], 'category_id' => $categoryId]);
        Notification::notifyUsers('admin',$id,'ticket_available','Un nouveau ticket #' . $id . ' a été créé.');
        Notification::notifyAllAvailableTechnicians($id,'Un nouveau ticket #' . $id . ' est disponible.');
        Activity::add((int) $user['id'],'Création ticket','Ticket #' . $id);
        flash('success', 'Ticket créé avec succès.');
        redirect('?action=ticket&id=' . $id);
    }
}
if ($action === 'status' && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($user['role'], ['technician','admin'], true)) {
    verify_csrf();
    $ticketId = (int) $_POST['id'];
    $ticket = Ticket::find($ticketId, $user);
    if (!$ticket || ($user['role'] === 'technician' && (int) ($ticket['technician_id'] ?? 0) !== (int) $user['id'])) {
        http_response_code(404);
        exit('Ticket introuvable.');
    }
    $status = $_POST['status'] ?? '';
    if (!in_array($status, ['ouvert','en_cours','en_attente','resolu','annule'], true)) {
        http_response_code(400);
        exit('Statut invalide.');
    }
    if ($user['role'] === 'technician') {
        if (!Ticket::updateStatusByTechnician($ticketId, (int) $user['id'], $status)) {
            http_response_code(403);
            exit('Accès refusé.');
        }
    } else {
        Ticket::updateStatus($ticketId, $status, (int) $user['id']);
        if ($status !== $ticket['status']) {
            $notificationType = $status === 'resolu'
                ? 'ticket_resolved'
                : ($ticket['status'] === 'resolu' && $status === 'ouvert'
                    ? 'ticket_reopened'
                    : 'ticket_status');
            Notification::notifyTicketChange(
                $ticketId,
                $notificationType,
                'Le statut du ticket #' . $ticketId . ' est passé de '
                    . str_replace('_', ' ', $ticket['status']) . ' à '
                    . str_replace('_', ' ', $status) . '.',
                (int) $user['id']
            );
        }
    }
    Activity::add((int) $user['id'], 'Modification du statut', 'Ticket #' . $ticketId . ' : ' . $status);
    redirect('?action=ticket&id=' . (int) $_POST['id']);
}
if ($action === 'intervention-save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($user['role'] !== 'technician') {
        http_response_code(403);
        exit('Accès refusé.');
    }

    $ticketId = (int) ($_POST['id'] ?? 0);
    $ticket = Ticket::find($ticketId, $user);
    if (!$ticket) {
        http_response_code(403);
        exit('Accès refusé.');
    }

    $occurredAtInput = trim($_POST['occurred_at'] ?? '');
    $occurredAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $occurredAtInput);
    $dateErrors = \DateTimeImmutable::getLastErrors();
    $description = trim($_POST['description'] ?? '');
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $solution = trim($_POST['solution'] ?? '');
    $result = trim($_POST['result'] ?? '');
    if (
        !$occurredAt
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $occurredAt->format('Y-m-d\TH:i') !== $occurredAtInput
        || $description === ''
        || $diagnosis === ''
        || $solution === ''
        || $result === ''
        || max(strlen($description), strlen($diagnosis), strlen($solution), strlen($result)) > 10000
    ) {
        flash('danger', 'Le compte rendu d’intervention est invalide.');
        redirect('?action=ticket&id=' . $ticketId);
    }

    if ((int) ($ticket['technician_id'] ?? 0) !== (int) $user['id']) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    try {
        Intervention::create(
            $user,
            $ticketId,
            $occurredAt->format('Y-m-d H:i:s'),
            $description,
            $diagnosis,
            $solution,
            $result
        );
    } catch (\DomainException) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if (Asset::isInstalled()) {
        Asset::recordTicketIntervention($ticketId, (int) $user['id']);
    }
    Activity::add((int) $user['id'], 'Intervention enregistrée', 'Ticket #' . $ticketId);
    flash('success', 'Compte rendu d’intervention enregistré.');
    redirect('?action=ticket&id=' . $ticketId);
}
if ($action === 'intervention-update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $interventionId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
    if ($interventionId === false || $interventionId < 1 || $ticketId === false || $ticketId < 1) {
        http_response_code(400);
        exit('Compte rendu invalide.');
    }
    $ticket = Ticket::find($ticketId, $user);
    if (!$ticket) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    $occurredAtInput = trim($_POST['occurred_at'] ?? '');
    $occurredAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $occurredAtInput);
    $dateErrors = \DateTimeImmutable::getLastErrors();
    $description = trim($_POST['description'] ?? '');
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $solution = trim($_POST['solution'] ?? '');
    $result = trim($_POST['result'] ?? '');
    if (
        !$occurredAt
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $occurredAt->format('Y-m-d\TH:i') !== $occurredAtInput
        || $description === ''
        || $diagnosis === ''
        || $solution === ''
        || $result === ''
        || max(strlen($description), strlen($diagnosis), strlen($solution), strlen($result)) > 10000
    ) {
        flash('danger', 'Le compte rendu d’intervention est invalide.');
        redirect('?action=ticket&id=' . $ticketId);
    }
    $updated = Intervention::updateOwn(
        (int) $interventionId,
        (int) $ticketId,
        (int) $user['id'],
        $occurredAt->format('Y-m-d H:i:s'),
        $description,
        $diagnosis,
        $solution,
        $result
    );
    if (!$updated) {
        http_response_code(403);
        exit('Vous ne pouvez modifier que vos propres comptes rendus.');
    }
    Activity::add((int) $user['id'], 'Intervention modifiée', 'Ticket #' . $ticketId);
    flash('success', 'Compte rendu d’intervention modifié.');
    redirect('?action=ticket&id=' . $ticketId);
}
if ($action === 'phone-call-create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!in_array($user['role'], ['technician', 'admin'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }

    $callerName = trim($_POST['caller_name'] ?? '');
    $phoneNumber = trim($_POST['phone_number'] ?? '');
    $direction = $_POST['direction'] ?? '';
    $calledAtInput = trim($_POST['called_at'] ?? '');
    $calledAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $calledAtInput);
    $dateErrors = \DateTimeImmutable::getLastErrors();
    $durationInput = trim($_POST['duration_minutes'] ?? '');
    $duration = $durationInput === '' ? null : filter_var($durationInput, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 4294967295],
    ]);
    $reason = trim($_POST['reason'] ?? '');
    $summary = trim($_POST['summary'] ?? '');
    $outcome = trim($_POST['outcome'] ?? '');
    $ticketInput = trim($_POST['ticket_id'] ?? '');
    $ticketId = $ticketInput === '' ? null : filter_var($ticketInput, FILTER_VALIDATE_INT);

    if (
        $callerName === ''
        || strlen($callerName) > 150
        || strlen($phoneNumber) > 40
        || !in_array($direction, ['entrant', 'sortant'], true)
        || !$calledAt
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $calledAt->format('Y-m-d\TH:i') !== $calledAtInput
        || ($durationInput !== '' && ($duration === false || $duration < 0))
        || $reason === ''
        || strlen($reason) > 255
        || $summary === ''
        || $outcome === ''
        || max(strlen($summary), strlen($outcome)) > 10000
        || ($ticketInput !== '' && ($ticketId === false || $ticketId < 1))
    ) {
        flash('danger', 'Les informations de l’appel sont invalides.');
        redirect('?action=phone-calls');
    }

    if ($ticketId !== null) {
        $callTicket = Ticket::find($ticketId, $user);
        if (
            !$callTicket
            || ($user['role'] === 'technician' && (int) ($callTicket['technician_id'] ?? 0) !== (int) $user['id'])
        ) {
            http_response_code(403);
            exit('Accès refusé au ticket associé.');
        }
    }

    PhoneCall::create(
        $callerName,
        $phoneNumber === '' ? null : $phoneNumber,
        $direction,
        $calledAt->format('Y-m-d H:i:s'),
        $duration,
        $reason,
        $summary,
        $outcome,
        $ticketId,
        $user
    );
    Activity::add((int) $user['id'], 'Appel enregistré', $ticketId === null ? 'Appel sans ticket associé' : 'Ticket #' . $ticketId);
    flash('success', 'Appel enregistré.');
    redirect('?action=phone-calls');
}
if ($action === 'assign' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $assigned = Ticket::assign((int) $_POST['id'], (int) ($_POST['technician_id'] ?? 0), (int) $user['id']);
    if ($assigned) {
        Activity::add((int) $user['id'], 'Affectation technicien', 'Ticket #' . (int) $_POST['id']);
    }
    flash(
        $assigned ? 'success' : 'warning',
        $assigned ? 'Affectation du ticket mise à jour.' : 'Affectation non modifiée. Vérifiez que le ticket existe et que le technicien sélectionné est actif.'
    );
    redirect('?action=ticket&id=' . (int) $_POST['id']);
}
if ($action === 'take-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'technician') {
    verify_csrf();
    if (Ticket::takeInCharge((int) $_POST['id'], (int) $user['id'])) {
        flash('success', 'Ticket pris en charge.');
    } else {
        flash('danger', 'Le ticket n\'est plus disponible.');
    }
    redirect('?action=ticket&id=' . (int) $_POST['id']);
}
if ($action === 'comment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $ticketId = (int) $_POST['id'];
    $ticket = Ticket::find($ticketId, $user);
    if (!$ticket) {
        http_response_code(404);
        exit('Ticket introuvable.');
    }
    $content = trim($_POST['content'] ?? '');
    if ($content === '') redirect('?action=ticket&id=' . $ticketId);
    if ($user['role'] === 'technician') {
        if (!Ticket::addTechnicianComment(
            $ticketId,
            (int) $user['id'],
            $content,
            ($_POST['kind'] ?? 'public') === 'internal'
        )) {
            http_response_code(403);
            exit('Accès refusé.');
        }
    } else {
        Ticket::addComment($ticketId, (int) $user['id'], $content);
        if ($user['role'] === 'employe' && $ticket['technician_id']) {
            Notification::add((int) $ticket['technician_id'],$ticketId,'comment','L’employé a ajouté un commentaire au ticket #' . $ticketId . '.');
        }
    }
    if ($user['role'] === 'technician' && ($_POST['kind'] ?? 'public') !== 'internal') {
        Notification::add((int) $ticket['user_id'], $ticketId, 'comment', 'Le technicien a répondu sur le ticket #' . $ticketId . '.');
    }
    redirect('?action=ticket&id=' . (int) $_POST['id']);
}
if ($action === 'edit-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'employe') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $data = [
        'title' => trim($_POST['title'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'priority' => $_POST['priority'] ?? '',
        'category_id' => (int) ($_POST['category_id'] ?? 0),
    ];
    if ($data['title'] === '' || $data['description'] === '' || !in_array($data['priority'], ['faible','normale','élevée','urgente'], true)) {
        flash('danger', 'Les informations du ticket sont invalides.');
    } elseif (!Ticket::updateByEmployee($id, (int) $user['id'], $data)) {
        flash('danger', 'Modification interdite.');
    } else {
        Activity::add((int) $user['id'], 'Modification du ticket', 'Ticket #' . $id);
        flash('success', 'Ticket modifié.');
    }
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'employee-status' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'employe') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $ticketBeforeChange = Ticket::find($id, $user);
    if (!Ticket::setStatusByUser($id, (int) $user['id'], $status)) {
        flash('danger', 'Cette opération n’est pas autorisée.');
    } else {
        if ($ticketBeforeChange && $status !== $ticketBeforeChange['status']) {
            Notification::notifyTicketChange(
                $id,
                $status === 'ouvert' ? 'ticket_reopened' : 'ticket_status',
                'Le demandeur a ' . ($status === 'ouvert' ? 'rouvert' : 'annulé')
                    . ' le ticket #' . $id . '.',
                (int) $user['id']
            );
        }
        Activity::add((int) $user['id'], 'Action employé', 'Ticket #' . $id . ' : ' . $status);
        flash('success', $status === 'annule' ? 'Ticket annulé.' : 'Réouverture demandée.');
    }
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'release-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'technician') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if (Ticket::release($id, (int) $user['id'])) {
        Notification::add((int) Ticket::find($id)['user_id'], $id, 'ticket', 'Votre ticket #' . $id . ' a été libéré.');
        flash('success', 'Ticket libéré.');
    } else flash('danger', 'Vous ne pouvez pas libérer ce ticket.');
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'transfer-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'technician') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $to = (int) ($_POST['technician_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    if (strlen($reason) > 500) {
        flash('danger', 'Le motif du transfert ne peut pas dépasser 500 caractères.');
    } elseif (Ticket::transfer($id, (int) $user['id'], $to, (int) $user['id'], $reason)) {
        Activity::add((int) $user['id'], 'Transfert du ticket', 'Ticket #' . $id . ($reason === '' ? '' : ' · ' . $reason));
        flash('success', 'Ticket transféré.');
    } else flash('danger', 'Transfert impossible.');
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'asset-report' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'technician') {
    verify_csrf();
    $assetId = (int) $_POST['id'];
    $description = trim($_POST['description']);
    if ($description === '' || strlen($description) > 4500) {
        flash('danger', 'La description du signalement est invalide.');
    } elseif (!Asset::isInstalled() || !Asset::reportIssue($assetId, (int) $user['id'], $description)) {
        flash('warning', 'Cet équipement est introuvable ou archivé.');
    } else {
        Activity::add((int) $user['id'], 'Signalement matériel défectueux', 'Équipement #' . $assetId . ' · ' . $description);
        flash('success', 'Le matériel a été signalé et placé en réparation.');
    }
    redirect('?action=technician-asset&id=' . $assetId);
}
if ($action === 'message-send' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'technician') {
    verify_csrf();
    $recipientId = (int) $_POST['recipient_id'];
    $messageBody = trim($_POST['body']);
    if (!TechnicianMessage::isInstalled()) {
        flash('warning', 'La messagerie n’est pas encore installée. Contactez un administrateur.');
    } elseif (strlen($messageBody) > 5000) {
        flash('danger', 'Le message dépasse la taille maximale autorisée.');
    } elseif (!TechnicianMessage::send((int) $user['id'], $recipientId, $messageBody)) {
        flash('danger', 'Destinataire ou message invalide.');
    } else {
        flash('success', 'Message envoyé.');
    }
    redirect('?action=messaging&with=' . $recipientId);
}
if ($action === 'priority' && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($user['role'], ['technician','admin'], true)) {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $priority = $_POST['priority'] ?? '';
    $ticket = Ticket::find($id, $user);
    if (!$ticket || ($user['role'] === 'technician' && (int) ($ticket['technician_id'] ?? 0) !== (int) $user['id']) || !in_array($priority, ['faible','normale','élevée','urgente'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    $previousPriority = $ticket['priority'];
    if ($user['role'] === 'technician' && !Ticket::updatePriorityByTechnician($id, (int) $user['id'], $priority)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    if ($user['role'] === 'admin') {
        Ticket::updatePriority($id, $priority);
    }
    if ($priority !== $previousPriority) {
        Notification::notifyTicketChange(
            $id,
            'ticket_priority',
            'La priorité du ticket #' . $id . ' est passée de '
                . $previousPriority . ' à ' . $priority . '.',
            (int) $user['id']
        );
    }
    Activity::add((int) $user['id'], 'Modification priorité', 'Ticket #' . $id . ' : ' . $priority);
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $ticket = Ticket::find($id, $user);
    if (!$ticket) { http_response_code(403); exit('Accès refusé.'); }
    if ($user['role'] === 'technician' && (int) ($ticket['technician_id'] ?? 0) !== (int) $user['id']) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    $attachmentId = isset($_FILES['attachment']) ? Attachment::add($id, (int) $user['id'], $_FILES['attachment']) : null;
    if ($attachmentId) Activity::add((int) $user['id'], 'Pièce jointe', 'Ticket #' . $id);
    flash($attachmentId ? 'success' : 'danger', $attachmentId ? 'Fichier ajouté.' : 'Fichier refusé.');
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'download') {
    $id = (int) ($_GET['id'] ?? 0);
    $attachment = Attachment::find($id);
    if (!$attachment) { http_response_code(404); exit('Fichier introuvable.'); }
    $ticket = Ticket::find((int) $attachment['ticket_id'], $user);
    if (!$ticket) { http_response_code(403); exit('Accès refusé.'); }
    $path = dirname(__DIR__) . '/private/uploads/' . basename($attachment['stored_name']);
    if (!is_file($path)) { http_response_code(404); exit('Fichier introuvable.'); }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . str_replace(['"',"\r","\n"], '', $attachment['original_name']) . '"');
    readfile($path);
    exit;
}
if ($action === 'notification-read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($user['role'] === 'employe') {
        Notification::markEmployeeRead((int) ($_POST['id'] ?? 0), (int) $user['id']);
    } else {
        Notification::markRead((int) ($_POST['id'] ?? 0), (int) $user['id']);
    }
    redirect('?action=notifications');
}
if ($action === 'notifications-read-all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($user['role'] === 'employe') {
        Notification::markAllEmployeeRead((int) $user['id']);
    } else {
        Notification::markAllRead((int) $user['id']);
    }
    redirect('?action=notifications');
}
if ($action === 'rate-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'employe') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $ticket = Ticket::find($id, $user);
    $rating = (int) ($_POST['rating'] ?? 0);
    if (!$ticket || $ticket['status'] !== 'resolu' || !$ticket['technician_id']) {
        http_response_code(403); exit('Évaluation non autorisée.');
    }
    if (Rating::add($id,(int)$user['id'],(int)$ticket['technician_id'],$rating,trim($_POST['comment'] ?? ''))) {
        Activity::add((int)$user['id'],'Évaluation ticket','Ticket #' . $id . ' : ' . $rating . '/5');
        flash('success','Évaluation enregistrée.');
    } else flash('danger','Évaluation impossible.');
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'knowledge-save' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $categoryId = (int) ($_POST['category_id'] ?? 0) ?: null;
    $id = (int) ($_POST['id'] ?? 0);
    if ($title === '' || $content === '') flash('danger','Titre et contenu requis.');
    elseif ($id) { Knowledge::update($id,$categoryId,$title,$content); flash('success','Article modifié.'); }
    else { Knowledge::create((int)$user['id'],$categoryId,$title,$content); flash('success','Article créé.'); }
    redirect('?action=knowledge');
}
if ($action === 'knowledge-toggle' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    Knowledge::setActive((int)($_POST['id'] ?? 0),(int)($_POST['active'] ?? 0) === 1);
    flash('success','Statut de l’article modifié.');
    redirect('?action=knowledge');
}
if (in_array($action, ['asset-create', 'asset-update'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $assetId = $action === 'asset-update' ? (int) $_POST['id'] : null;
    $name = trim($_POST['name']);
    $category = $_POST['category'];
    $brand = trim($_POST['brand']);
    $model = trim($_POST['model']);
    $serialNumber = trim($_POST['serial_number']);
    $inventoryNumber = trim($_POST['inventory_number']);
    $purchasedOn = trim($_POST['purchased_on']);
    $purchasePriceInput = trim($_POST['purchase_price']);
    $warrantyUntil = trim($_POST['warranty_until']);
    $status = $_POST['status'];
    $location = trim($_POST['location']);
    $assignedUserInput = $_POST['assigned_user_id'];
    $description = trim($_POST['description']);
    $assignedUserId = $assignedUserInput === '' || $assignedUserInput === '0'
        ? null
        : filter_var($assignedUserInput, FILTER_VALIDATE_INT);
    $purchasePrice = $purchasePriceInput === '' ? null : $purchasePriceInput;
    $validPrice = $purchasePrice === null
        || (preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $purchasePrice) === 1 && (float) $purchasePrice <= 99999999.99);
    $validDates = ($purchasedOn === '' || valid_date($purchasedOn))
        && ($warrantyUntil === '' || valid_date($warrantyUntil));
    $validStatus = in_array($status, ['available', 'assigned', 'repair', 'out_of_service'], true);
    $validAsset = $name !== ''
        && strlen($name) <= 150
        && isset(Asset::categories()[$category])
        && strlen($brand) <= 100
        && strlen($model) <= 100
        && strlen($serialNumber) <= 150
        && strlen($inventoryNumber) <= 100
        && strlen($location) <= 150
        && strlen($description) <= 10000
        && $validStatus
        && $validPrice
        && $validDates
        && ($assignedUserId === null || (is_int($assignedUserId) && Asset::activeUserExists($assignedUserId)))
        && ($status !== 'assigned' || $assignedUserId !== null)
        && ($status !== 'available' || $assignedUserId === null);

    if (!$validAsset) {
        flash('danger', 'Vérifiez les informations de l’équipement et les numéros déjà enregistrés.');
        redirect($assetId === null ? '?action=assets' : '?action=assets&edit=' . $assetId);
    }

    $data = [
        'name' => $name,
        'category' => $category,
        'brand' => $brand === '' ? null : $brand,
        'model' => $model === '' ? null : $model,
        'serial_number' => $serialNumber === '' ? null : $serialNumber,
        'inventory_number' => $inventoryNumber === '' ? null : $inventoryNumber,
        'purchased_on' => $purchasedOn === '' ? null : $purchasedOn,
        'purchase_price' => $purchasePrice,
        'warranty_until' => $warrantyUntil === '' ? null : $warrantyUntil,
        'status' => $status,
        'location' => $location === '' ? null : $location,
        'assigned_user_id' => $assignedUserId,
        'description' => $description === '' ? null : $description,
    ];
    if (!Asset::identifiersAvailable($data['serial_number'], $data['inventory_number'], $assetId)) {
        flash('danger', 'Le numéro de série ou le numéro d’inventaire est déjà utilisé.');
        redirect($assetId === null ? '?action=assets' : '?action=assets&edit=' . $assetId);
    }

    try {
        if ($assetId === null) {
            $assetId = Asset::create($data, (int) $user['id']);
            Activity::add((int) $user['id'], 'Création équipement', 'Équipement #' . $assetId);
            flash('success', 'Équipement ajouté au parc.');
        } elseif (Asset::update($assetId, $data, (int) $user['id'])) {
            Activity::add((int) $user['id'], 'Modification équipement', 'Équipement #' . $assetId);
            flash('success', 'Équipement modifié.');
        } else {
            flash('danger', 'Équipement introuvable ou déjà archivé.');
        }
    } catch (\PDOException $exception) {
        if ((string) $exception->getCode() !== '23000') {
            throw $exception;
        }
        flash('danger', 'Le numéro de série ou le numéro d’inventaire est déjà utilisé.');
    }
    redirect('?action=asset&id=' . $assetId);
}
if ($action === 'asset-archive' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $assetId = (int) $_POST['id'];
    if (Asset::archive($assetId, (int) $user['id'])) {
        Activity::add((int) $user['id'], 'Archivage équipement', 'Équipement #' . $assetId);
        flash('success', 'Équipement archivé.');
    } else {
        flash('danger', 'Équipement introuvable ou déjà archivé.');
    }
    redirect('?action=asset&id=' . $assetId);
}
if ($action === 'asset-ticket-link' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $assetId = (int) $_POST['asset_id'];
    $ticketId = (int) $_POST['ticket_id'];
    if (Asset::linkTicket($ticketId, $assetId, (int) $user['id'])) {
        Activity::add((int) $user['id'], 'Association équipement-ticket', 'Équipement #' . $assetId . ' · ticket #' . $ticketId);
        flash('success', 'Équipement associé au ticket.');
    } else {
        flash('warning', 'Association impossible : vérifiez le ticket, l’équipement ou un éventuel doublon.');
    }
    redirect('?action=ticket&id=' . $ticketId);
}
if ($action === 'profile-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $currentPassword = $_POST['current_password'];
    $newPassword = $_POST['new_password'];
    if (strlen($newPassword) < 8 || $newPassword !== $_POST['confirm_password']) {
        flash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères et sa confirmation doit correspondre.');
    } elseif (!User::changePassword((int) $user['id'], $currentPassword, $newPassword)) {
        flash('danger', 'Le mot de passe actuel est incorrect.');
    } else {
        flash('success', 'Votre mot de passe a été modifié.');
    }
    redirect('?action=profile');
}
if ($action === 'profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (in_array($user['role'], ['employe', 'technician'], true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($name === '' || strlen($name) > 100 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('danger', 'Informations personnelles invalides.');
    } elseif ($password !== '' && strlen($password) < 8) {
        flash('danger', 'Le mot de passe doit contenir 8 caractères.');
    } elseif (!User::updatePersonalProfile((int) $user['id'], $name, $email)) {
        flash('danger', 'Cette adresse email est déjà utilisée.');
    } else {
        if ($password !== '') {
            User::updatePassword((int) $user['id'], $password);
            flash('success', 'Profil et mot de passe modifiés.');
        } else flash('success', 'Profil modifié.');
        $_SESSION['user']['name'] = $name;
    }
    redirect('?action=profile');
}
if ($action === 'create-user' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $role = $_POST['role'] ?? 'employe';
    if (trim($_POST['name'] ?? '') === '' || !filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL) || strlen($_POST['password'] ?? '') < 8 || !in_array($role, ['employe', 'technician', 'admin'], true)) {
        flash('danger', 'Les données utilisateur sont invalides (mot de passe : 8 caractères minimum).');
    } else {
        User::create(trim($_POST['name']), trim($_POST['email']), $_POST['password'], $role);
        Activity::add((int) $user['id'], 'Création utilisateur', 'Compte créé avec le rôle ' . $role);
        flash('success', 'Utilisateur créé.');
    }
    redirect('?action=users');
}
if ($action === 'create-category' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    if (trim($_POST['name'] ?? '') !== '') {
        Category::create(trim($_POST['name']), trim($_POST['description'] ?? ''));
        Activity::add((int) $user['id'], 'Création catégorie', trim($_POST['name']));
        flash('success', 'Catégorie créée.');
    }
    redirect('?action=categories');
}
if ($action === 'edit-category' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($name === '' || !Category::update($id, $name, $description)) flash('danger', 'Modification impossible.');
    else {
        Activity::add((int) $user['id'], 'Modification catégorie', 'Catégorie #' . $id);
        flash('success', 'Catégorie modifiée.');
    }
    redirect('?action=categories');
}
if ($action === 'delete-category' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    if (Category::deleteIfUnused((int) ($_POST['id'] ?? 0))) {
        Activity::add((int) $user['id'], 'Suppression catégorie', 'Catégorie #' . (int) $_POST['id']);
        flash('success', 'Catégorie supprimée.');
    }
    else flash('danger', 'Catégorie utilisée par des tickets.');
    redirect('?action=categories');
}
if ($action === 'admin-edit-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? '';
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    if ($title === '' || $description === '' || !in_array($priority, ['faible','normale','élevée','urgente'], true)) {
        flash('danger', 'Informations du ticket invalides.');
    } else {
        $pdo = \App\Database::connection();
        $statement = $pdo->prepare('UPDATE tickets SET title=?,description=?,priority=?,category_id=?,updated_at=NOW() WHERE id=? AND deleted_at IS NULL');
        $statement->execute([$title,$description,$priority,$categoryId,$id]);
        Activity::add((int) $user['id'], 'Modification ticket', 'Ticket #' . $id);
        flash('success', 'Ticket modifié.');
    }
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'delete-ticket') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Méthode non autorisée.');
    }
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Accès refusé.');
    }
    verify_csrf();
    $ticketId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($ticketId === false || $ticketId < 1 || $ticketId > 4294967295) {
        http_response_code(400);
        exit('Identifiant de ticket invalide.');
    }
    if (Ticket::softDelete($ticketId)) {
        Activity::add((int) $user['id'], 'Ticket placé en corbeille', 'Ticket #' . $ticketId);
        flash('success', 'Ticket déplacé dans la corbeille.');
    } else {
        flash('danger', 'Ticket introuvable ou déjà dans la corbeille.');
    }
    redirect('?action=tickets');
}
if ($action === 'restore-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    Ticket::restore((int) $_POST['id']);
    Activity::add((int) $user['id'], 'Ticket restauré', 'Ticket #' . (int) $_POST['id']);
    flash('success', 'Ticket restauré.');
    redirect('?action=trash');
}
if ($action === 'update-user' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['employe', 'technician', 'admin'], true)) {
        flash('danger', 'Les données utilisateur sont invalides.');
    } else {
        if (User::updateProfile($id, $name, $email, $role)) {
            Activity::add((int) $user['id'], 'Modification utilisateur', 'Compte #' . $id . ' · rôle ' . $role);
            flash('success', 'Utilisateur modifié.');
        } else {
            flash('danger', 'Le dernier administrateur actif ne peut pas être rétrogradé.');
        }
    }
    redirect('?action=users');
}
if ($action === 'toggle-user' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $active = (bool) ((int) ($_POST['active'] ?? 0));
    if (User::setActive($id, $active)) {
        Activity::add((int) $user['id'], $active ? 'Réactivation utilisateur' : 'Désactivation utilisateur', 'Compte #' . $id);
        flash('success', $active ? 'Utilisateur réactivé.' : 'Utilisateur désactivé.');
    } else {
        flash('danger', 'Le dernier administrateur actif ne peut pas être désactivé.');
    }
    redirect('?action=users');
}
if ($action === 'export' && $user['role'] === 'admin') {
    $type = $_GET['type'] ?? 'tickets';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '.csv"');
    $output = fopen('php://output', 'w');
    if ($type === 'users') {
        fputcsv($output, ['ID','Nom','Email','Role','Actif','Cree le']);
        foreach (User::all() as $row) fputcsv($output, [$row['id'],$row['name'],$row['email'],$row['role'],$row['is_active'],$row['created_at']]);
    } elseif ($type === 'ratings') {
        fputcsv($output,['Ticket','Employe','Technicien','Note','Commentaire','Date']);
        $pdo=\App\Database::connection();
        $rows=$pdo->query('SELECT r.*,e.name employee_name,t.name technician_name FROM ticket_ratings r JOIN users e ON e.id=r.employee_id JOIN users t ON t.id=r.technician_id ORDER BY r.created_at DESC')->fetchAll();
        foreach($rows as $row) fputcsv($output,[$row['ticket_id'],$row['employee_name'],$row['technician_name'],$row['rating'],$row['comment'],$row['created_at']]);
    } else {
        fputcsv($output, ['ID','Titre','Description','Priorite','Statut','Createur','Technicien','Categorie','Date']);
        $pdo = \App\Database::connection();
        $rows = $pdo->query(
            'SELECT t.*,creator.name creator_name,tech.name technician_name,c.name category_name
             FROM tickets t JOIN users creator ON creator.id=t.user_id JOIN categories c ON c.id=t.category_id
             LEFT JOIN users tech ON tech.id=t.technician_id
             WHERE t.deleted_at IS NULL ORDER BY t.id'
        )->fetchAll();
        foreach ($rows as $row) fputcsv($output, [$row['id'],$row['title'],$row['description'],$row['priority'],$row['status'],$row['creator_name'],$row['technician_name'],$row['category_name'],$row['created_at']]);
    }
    fclose($output);
    exit;
}
if ($action === 'settings' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $pdo = \App\Database::connection();
    $statement = $pdo->prepare('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    foreach (['app_name','support_email','ticket_prefix'] as $key) {
        $statement->execute([$key, trim($_POST[$key] ?? '')]);
    }
    Activity::add((int) $user['id'], 'Modification paramètres', 'Paramètres généraux');
    flash('success', 'Paramètres enregistrés.');
    redirect('?action=settings');
}
if ($action === 'sla-save' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    $priority = $_POST['priority'] ?? '';
    $first = (int) ($_POST['first_response_minutes'] ?? 0);
    $resolution = (int) ($_POST['resolution_minutes'] ?? 0);
    if (!in_array($priority,['faible','normale','élevée','urgente'],true) || $first < 1 || $resolution < 1) {
        flash('danger','Règles SLA invalides.');
    } else {
        $statement = \App\Database::connection()->prepare('UPDATE sla_settings SET first_response_minutes=?,resolution_minutes=? WHERE priority=?');
        $statement->execute([$first,$resolution,$priority]);
        Activity::add((int)$user['id'],'Modification SLA','Priorité ' . $priority);
        flash('success','Règle SLA enregistrée.');
    }
    redirect('?action=sla');
}

$title = 'Connexion';
$content = '';
$queryString = static fn(string $key, string $default = ''): string =>
    isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : $default;
if ($action === 'login') {
    ob_start(); ?>
    <div class="auth-card">
      <h1 class="h3 mb-4">Connexion à HelpDesk Pro</h1>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="login">
        <label class="form-label">Adresse email</label><input class="form-control mb-3" type="email" name="email" required>
        <label class="form-label">Mot de passe</label><input class="form-control mb-3" type="password" name="password" required>
        <button class="btn btn-primary w-100">Se connecter</button>
      </form>
    </div>
    <?php $content = ob_get_clean();
} elseif ($action === 'dashboard' && $user['role'] === 'employe') {
    $title = 'Mon espace';
    $stats = Ticket::stats($user);
    $recentTickets = Ticket::search($user, [
        'q' => '',
        'status' => '',
        'priority' => '',
        'category_id' => '',
        'technician_id' => '',
    ], 1, 'updated_desc');
    $resolutionNotifications = Notification::employeeResolutionNotifications((int) $user['id'], 5);
    $firstName = explode(' ', trim($user['name']))[0] ?: $user['name'];
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><p class="employee-eyebrow mb-1"><?= e(date('d/m/Y')) ?></p><h1 class="h2 mb-1">Bonjour <?= e($firstName) ?></h1><p class="text-muted mb-0">Voici le suivi de vos demandes de support.</p></div>
      <a class="btn btn-primary" href="?action=new-ticket">Créer un ticket</a>
    </div>
    <section class="mb-4" aria-label="Résumé de mes tickets">
      <div class="row g-3">
        <?php foreach (['ouvert' => 'Ouverts', 'en_cours' => 'En cours', 'en_attente' => 'En attente', 'resolu' => 'Résolus'] as $key => $label): ?>
          <div class="col-12 col-sm-6 col-xl-3"><article class="card employee-stat-card h-100"><div class="card-body"><span><?= e($label) ?></span><strong><?= (int) ($stats[$key] ?? 0) ?></strong><a href="?action=tickets&status=<?= e($key) ?>">Voir mes tickets</a></div></article></div>
        <?php endforeach; ?>
      </div>
    </section>
    <section class="card employee-card mb-4">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center gap-3 mb-3"><h2 class="h4 mb-0">Mes tickets récents</h2><a href="?action=tickets">Voir tous mes tickets</a></div>
        <?php if (!$recentTickets['items']): ?><p class="employee-empty-state mb-0">Vous n’avez pas encore créé de ticket.</p>
        <?php else: ?><div class="list-group list-group-flush">
          <?php foreach (array_slice($recentTickets['items'], 0, 5) as $ticket): ?>
            <a class="list-group-item list-group-item-action px-0 d-flex flex-wrap justify-content-between gap-2" href="?action=ticket&id=<?= (int) $ticket['id'] ?>"><span><strong>#<?= (int) $ticket['id'] ?> · <?= e($ticket['title']) ?></strong><small class="d-block text-muted"><?= e(date('d/m/Y', strtotime($ticket['created_at']))) ?></small></span><span class="employee-status employee-status-<?= e($ticket['status']) ?>"><?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span></a>
          <?php endforeach; ?>
        </div><?php endif; ?>
      </div>
    </section>
    <section class="card employee-card">
      <div class="card-body"><div class="d-flex justify-content-between align-items-center gap-3 mb-3"><h2 class="h4 mb-0">Résolutions récentes</h2><a href="?action=notifications">Voir mes notifications</a></div>
        <?php if (!$resolutionNotifications): ?><p class="employee-empty-state mb-0">Aucune résolution récente.</p>
        <?php else: ?><ul class="list-group list-group-flush"><?php foreach ($resolutionNotifications as $notification): ?><li class="list-group-item px-0"><a href="?action=ticket&id=<?= (int) $notification['ticket_id'] ?>"><?= e($notification['message']) ?></a><small class="d-block text-muted"><?= e(date('d/m/Y H:i', strtotime($notification['created_at']))) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
      </div>
    </section>
    <?php $content = ob_get_clean();
} elseif ($action === 'dashboard' && $user['role'] === 'technician') {
    $title = 'Espace technicien';
    $technicianId = (int) $user['id'];
    $stats = Ticket::technicianDashboardStats($technicianId);
    $priorities = Ticket::technicianPriorities($technicianId);
    $recentInterventions = Intervention::recentForTechnician($technicianId);
    $recentTicketChanges = Ticket::technicianRecentChanges($technicianId);
    $recentCalls = PhoneCall::recentForTechnician($technicianId);
    $employeeReplies = Ticket::technicianEmployeeReplies($technicianId);
    ob_start(); ?>
    <section class="technician-welcome mb-4">
      <div>
        <p class="technician-eyebrow mb-2">ESPACE TECHNICIEN · <?= e(date('d/m/Y')) ?></p>
        <h1 class="h2 mb-2">Bonjour <?= e(explode(' ', trim($user['name']))[0] ?: $user['name']) ?>, voici votre activité.</h1>
        <p class="mb-0">Retrouvez vos tickets, les priorités du support et les dernières interventions depuis un seul endroit.</p>
      </div>
      <a class="btn btn-light" href="?action=tickets">Ouvrir le centre des tickets</a>
    </section>

    <section class="card technician-card mb-4" aria-label="Accès rapides aux outils">
      <div class="card-body d-flex flex-wrap align-items-center gap-2">
        <strong class="me-2">Outils rapides</strong>
        <a class="btn btn-sm btn-outline-primary" href="?action=phone-calls">Journal des appels</a>
        <a class="btn btn-sm btn-outline-primary" href="?action=technician-stats">Mes statistiques</a>
        <a class="btn btn-sm btn-outline-primary" href="?action=knowledge">Base de connaissances</a>
      </div>
    </section>

    <section class="mb-4" aria-label="Statistiques des tickets qui me sont assignés">
      <div class="row g-3">
        <?php foreach ([
            'assigned' => ['Tickets assignés', 'technician-stat-assigned'],
            'to_process' => ['À traiter', 'technician-stat-open'],
            'in_progress' => ['En cours', 'technician-stat-progress'],
            'waiting' => ['En attente', 'technician-stat-waiting'],
            'resolved' => ['Résolus', 'technician-stat-resolved'],
        ] as $key => [$label, $class]): ?>
          <div class="col-6 col-xl">
            <article class="card technician-stat-card h-100 <?= e($class) ?>">
              <div class="card-body"><span><?= e($label) ?></span><strong><?= (int) $stats[$key] ?></strong></div>
            </article>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card technician-card mb-4">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
          <div><p class="technician-eyebrow mb-1">À surveiller</p><h2 class="h4 mb-1">Mes priorités</h2><p class="text-muted mb-0">Urgences, tickets anciens, attente de réponse et échéances SLA.</p></div>
          <a class="btn btn-sm btn-outline-primary" href="?action=tickets">Voir tous les tickets</a>
        </div>
        <?php if (!$priorities): ?>
          <p class="technician-empty-state mb-0">Aucune priorité urgente ou en dépassement. Vous pouvez consulter les tickets disponibles à traiter.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table technician-table align-middle mb-0">
              <thead><tr><th>Ticket</th><th>Demandeur</th><th>Priorité / statut</th><th>Signalements</th><th>Créé le</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($priorities as $ticket): ?>
                <tr>
                  <td><a class="technician-ticket-link" href="?action=ticket&id=<?= (int) $ticket['id'] ?>"><span class="d-block text-muted small">#<?= (int) $ticket['id'] ?> · <?= e($ticket['category_name']) ?></span><strong><?= e($ticket['title']) ?></strong></a></td>
                  <td><?= e($ticket['creator_name']) ?></td>
                  <td><span class="technician-priority technician-priority-<?= e(match ($ticket['priority']) {'urgente' => 'urgent', 'élevée' => 'high', 'faible' => 'low', default => 'normal'}) ?>"><?= e(ucfirst($ticket['priority'])) ?></span><span class="d-block mt-1 text-muted small"><?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span></td>
                  <td><div class="technician-priority-flags"><?php foreach ($ticket['priority_flags'] as $flag): ?><span class="technician-priority-flag <?= str_contains($flag, 'dépassé') ? 'is-overdue' : (str_contains($flag, 'Urgent') ? 'is-urgent' : '') ?>"><?= e($flag) ?></span><?php endforeach; ?></div></td>
                  <td><time datetime="<?= e(date('c', strtotime($ticket['created_at']))) ?>"><?= e(date('d/m/Y H:i', strtotime($ticket['created_at']))) ?></time></td>
                  <td><a class="btn btn-sm btn-primary" href="?action=ticket&id=<?= (int) $ticket['id'] ?>">Traiter</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="technician-activity-grid">
      <article class="card technician-card">
        <div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h2 class="h5 mb-0">Dernières interventions</h2><a href="?action=interventions">Tout voir</a></div>
          <?php if (!$recentInterventions): ?><p class="technician-empty-state mb-0">Aucun compte rendu enregistré.</p><?php else: ?><ul class="technician-activity-list"><?php foreach ($recentInterventions as $item): ?><li><a href="?action=ticket&id=<?= (int) $item['ticket_id'] ?>"><strong>#<?= (int) $item['ticket_id'] ?> · <?= e($item['ticket_title']) ?></strong></a><span><?= e($item['description']) ?></span><small><?= e(date('d/m/Y H:i', strtotime($item['occurred_at']))) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
      </article>
      <article class="card technician-card">
        <div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h2 class="h5 mb-0">Tickets récemment modifiés</h2><a href="?action=tickets">Centre tickets</a></div>
          <?php if (!$recentTicketChanges): ?><p class="technician-empty-state mb-0">Aucune modification récente de vos tickets.</p><?php else: ?><ul class="technician-activity-list"><?php foreach ($recentTicketChanges as $item): ?><li><a href="?action=ticket&id=<?= (int) $item['ticket_id'] ?>"><strong>#<?= (int) $item['ticket_id'] ?> · <?= e($item['title']) ?></strong></a><span><?= e($item['action']) ?><?= $item['new_status'] ? ' · ' . e(ucfirst(str_replace('_', ' ', $item['new_status']))) : '' ?></span><small><?= e(date('d/m/Y H:i', strtotime($item['created_at']))) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
      </article>
      <article class="card technician-card">
        <div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h2 class="h5 mb-0">Appels enregistrés</h2><a href="?action=phone-calls">Journal des appels</a></div>
          <?php if (!$recentCalls): ?><p class="technician-empty-state mb-0">Aucun appel enregistré par vous.</p><?php else: ?><ul class="technician-activity-list"><?php foreach ($recentCalls as $item): ?><li><strong><?= e($item['direction'] === 'entrant' ? 'Entrant' : 'Sortant') ?> · <?= e($item['caller_name']) ?></strong><span><?= e($item['reason']) ?><?= $item['ticket_id'] ? ' · Ticket #' . (int) $item['ticket_id'] : '' ?></span><small><?= e(date('d/m/Y H:i', strtotime($item['called_at']))) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
      </article>
      <article class="card technician-card">
        <div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h2 class="h5 mb-0">Réponses des employés</h2><a href="?action=tickets">Tickets suivis</a></div>
          <?php if (!$employeeReplies): ?><p class="technician-empty-state mb-0">Aucune nouvelle réponse des employés.</p><?php else: ?><ul class="technician-activity-list"><?php foreach ($employeeReplies as $item): ?><li><a href="?action=ticket&id=<?= (int) $item['ticket_id'] ?>"><strong>#<?= (int) $item['ticket_id'] ?> · <?= e($item['title']) ?></strong></a><span><?= e($item['employee_name']) ?> : <?= e($item['content']) ?></span><small><?= e(date('d/m/Y H:i', strtotime($item['created_at']))) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
      </article>
    </section>
    <?php $content = ob_get_clean();
} elseif ($action === 'dashboard') {
    $title = 'Tableau de bord';
    $period = is_string($_GET['period'] ?? null) ? $_GET['period'] : '30d';
    if (!in_array($period, ['today', '7d', '30d', '90d', 'year', 'custom'], true)) {
        $period = '30d';
    }
    $today = new DateTimeImmutable('today');
    [$defaultFrom, $defaultTo] = match ($period) {
        'today' => [$today->format('Y-m-d'), $today->format('Y-m-d')],
        '7d' => [$today->modify('-6 days')->format('Y-m-d'), $today->format('Y-m-d')],
        '90d' => [$today->modify('-89 days')->format('Y-m-d'), $today->format('Y-m-d')],
        'year' => [$today->format('Y-01-01'), $today->format('Y-m-d')],
        'custom' => [date('Y-m-01'), date('Y-m-d')],
        default => [$today->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d')],
    };
    $from = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : $defaultFrom;
    $to = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : $defaultTo;
    if (($from !== '' && !valid_date($from)) || ($to !== '' && !valid_date($to)) || ($from !== '' && $to !== '' && $from > $to)) {
        flash('danger', 'La période sélectionnée est invalide.');
        $from = $defaultFrom;
        $to = $defaultTo;
    }
    $stats = Ticket::stats($user, $from === '' ? null : $from, $to === '' ? null : $to);
    $dailyStats = Ticket::dailyStats($user, $from === '' ? null : $from, $to === '' ? null : $to);
    $technicianStats = $user['role'] === 'admin'
        ? Ticket::technicianStats($from === '' ? null : $from, $to === '' ? null : $to)
        : [];
    if ($user['role'] === 'admin') {
        $pdo = \App\Database::connection();
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $activeTechnicianCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='technician' AND is_active=1")->fetchColumn();
        $overdueCount = (int) $pdo->query(
            "SELECT COUNT(*)
             FROM tickets t
             JOIN sla_settings sla ON sla.priority=t.priority
             WHERE t.deleted_at IS NULL
               AND t.status IN ('ouvert','en_cours','en_attente')
               AND (
                    DATE_ADD(t.created_at, INTERVAL sla.resolution_minutes MINUTE) < NOW()
                    OR (
                        DATE_ADD(t.created_at, INTERVAL sla.first_response_minutes MINUTE) < NOW()
                        AND NOT EXISTS (
                            SELECT 1 FROM comments c
                            JOIN users responder ON responder.id=c.user_id
                            WHERE c.ticket_id=t.id AND c.is_internal=0
                              AND responder.role IN ('technician','admin')
                              AND c.created_at <= DATE_ADD(t.created_at, INTERVAL sla.first_response_minutes MINUTE)
                        )
                    )
               )"
        )->fetchColumn();
        $priorityStatement = $pdo->prepare(
            "SELECT priority,COUNT(*) total FROM tickets
             WHERE deleted_at IS NULL
               AND created_at>=:priority_from
               AND created_at<DATE_ADD(:priority_to, INTERVAL 1 DAY)
             GROUP BY priority
             ORDER BY FIELD(priority,'urgente','élevée','normale','faible')"
        );
        $priorityStatement->execute(['priority_from' => $from . ' 00:00:00', 'priority_to' => $to . ' 00:00:00']);
        $priorityRows = $priorityStatement->fetchAll();
        $categoryStatement = $pdo->prepare(
            "SELECT c.name,COUNT(t.id) total
             FROM categories c LEFT JOIN tickets t ON t.category_id=c.id AND t.deleted_at IS NULL
               AND t.created_at>=:category_from
               AND t.created_at<DATE_ADD(:category_to, INTERVAL 1 DAY)
             GROUP BY c.id,c.name ORDER BY total DESC,c.name LIMIT 8"
        );
        $categoryStatement->execute(['category_from' => $from . ' 00:00:00', 'category_to' => $to . ' 00:00:00']);
        $categoryRows = $categoryStatement->fetchAll();
        $resolutionRows = $pdo->prepare(
            "SELECT DATE(h.created_at) day,COUNT(DISTINCT h.ticket_id) total
             FROM ticket_history h JOIN tickets t ON t.id=h.ticket_id
             WHERE h.new_status='resolu' AND t.deleted_at IS NULL
               AND h.created_at>=:from_date
               AND h.created_at<DATE_ADD(:to_date, INTERVAL 1 DAY)
             GROUP BY DATE(h.created_at) ORDER BY day"
        );
        $resolutionRows->execute(['from_date' => $from . ' 00:00:00', 'to_date' => $to . ' 00:00:00']);
        $resolvedByDay = [];
        foreach ($resolutionRows->fetchAll() as $row) {
            $resolvedByDay[$row['day']] = (int) $row['total'];
        }
        $recentActivity = array_slice(Activity::all(), 0, 8);
        $chartDays = array_slice($dailyStats, -14);
        $maxDaily = 1;
        foreach ($chartDays as $day) {
            $maxDaily = max($maxDaily, (int) $day['total'], $resolvedByDay[$day['day']] ?? 0);
        }
        $maxCategory = max(1, ...array_map(static fn(array $row): int => (int) $row['total'], $categoryRows));
        $maxPriority = max(1, ...array_map(static fn(array $row): int => (int) $row['total'], $priorityRows));
        ob_start(); ?>
        <section class="admin-welcome mb-4">
          <div><p class="admin-eyebrow mb-2">CENTRE DE PILOTAGE · <?= e(date('d/m/Y')) ?></p><h1 class="h2 mb-2">Bonjour <?= e(explode(' ', trim($user['name']))[0] ?: $user['name']) ?>.</h1><p class="mb-0">Voici la situation de votre support informatique. Les indicateurs de tickets excluent la corbeille.</p></div>
          <div class="admin-welcome-actions"><a class="btn btn-light" href="?action=notifications">Notifications <span class="badge text-bg-primary"><?= Notification::unreadCount((int) $user['id']) ?></span></a><a class="btn btn-outline-light" href="?action=profile">Mon profil</a></div>
        </section>
        <section class="card admin-card mb-4"><div class="card-body"><form method="get" class="row g-3 align-items-end"><input type="hidden" name="action" value="dashboard">
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="adminPeriod">Période d’analyse</label><select class="form-select" id="adminPeriod" name="period"><?php foreach (['today' => 'Aujourd’hui', '7d' => '7 derniers jours', '30d' => '30 derniers jours', '90d' => '90 derniers jours', 'year' => 'Cette année', 'custom' => 'Période personnalisée'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $period === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="adminFrom">Du</label><input class="form-control" id="adminFrom" type="date" name="from" value="<?= e($from) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="adminTo">Au</label><input class="form-control" id="adminTo" type="date" name="to" value="<?= e($to) ?>"></div>
          <div class="col-sm-6 col-lg-3"><button class="btn btn-primary w-100">Actualiser les indicateurs</button></div>
        </form></div></section>
        <section class="row g-3 mb-4" aria-label="Indicateurs de support">
          <?php foreach ([
              ['Tickets au total', $stats['total'], 'admin-kpi-indigo', 'sur la période'],
              ['Ouverts', $stats['ouvert'], 'admin-kpi-blue', 'à prendre en charge'],
              ['En cours', $stats['en_cours'], 'admin-kpi-cyan', 'en traitement'],
              ['En attente', $stats['en_attente'], 'admin-kpi-amber', 'retour attendu'],
              ['Résolus', $stats['resolu'], 'admin-kpi-green', 'résolution distincte des annulations'],
              ['Annulés', $stats['annule'], 'admin-kpi-gray', 'non comptés comme résolus'],
              ['SLA en retard', $overdueCount, 'admin-kpi-red', 'tickets actifs hors délai'],
              ['Utilisateurs', $userCount, 'admin-kpi-purple', $activeTechnicianCount . ' technicien(s) actif(s)'],
          ] as [$label, $value, $class, $detail]): ?>
            <div class="col-6 col-xl-3"><article class="card admin-kpi <?= e($class) ?> h-100"><div class="card-body"><span><?= e($label) ?></span><strong><?= (int) $value ?></strong><small><?= e($detail) ?></small></div></article></div>
          <?php endforeach; ?>
        </section>
        <section class="row g-4 mb-4">
          <div class="col-xl-8"><article class="card admin-card h-100"><div class="card-body"><div class="admin-section-heading"><div><p class="admin-eyebrow mb-1">TENDANCE</p><h2 class="h5 mb-0">Tickets créés et résolus</h2></div><span class="admin-chart-legend"><i class="is-created"></i>Créés <i class="is-resolved"></i>Résolus</span></div>
            <?php if (!$chartDays): ?><p class="admin-empty">Aucune donnée sur cette période.</p><?php else: ?><div class="admin-bar-chart" role="img" aria-label="Graphique des tickets créés et résolus par jour"><?php foreach ($chartDays as $day): $createdHeight = max(3, (int) round((int) $day['total'] * 100 / $maxDaily)); $resolvedHeight = max(3, (int) round(($resolvedByDay[$day['day']] ?? 0) * 100 / $maxDaily)); ?><div class="admin-chart-column" title="<?= e(date('d/m', strtotime($day['day']))) ?> : <?= (int) $day['total'] ?> créé(s), <?= (int) ($resolvedByDay[$day['day']] ?? 0) ?> résolu(s)"><div class="admin-chart-bars"><i class="is-created" style="height:<?= $createdHeight ?>%"></i><i class="is-resolved" style="height:<?= $resolvedHeight ?>%"></i></div><small><?= e(date('d/m', strtotime($day['day']))) ?></small></div><?php endforeach; ?></div><?php endif; ?>
          </div></article></div>
          <div class="col-xl-4"><article class="card admin-card h-100"><div class="card-body"><div class="admin-section-heading mb-3"><div><p class="admin-eyebrow mb-1">RÉPARTITION</p><h2 class="h5 mb-0">Par statut</h2></div></div>
            <?php foreach (['ouvert' => ['Ouverts', 'is-open'], 'en_cours' => ['En cours', 'is-progress'], 'en_attente' => ['En attente', 'is-waiting'], 'resolu' => ['Résolus', 'is-resolved'], 'annule' => ['Annulés', 'is-cancelled']] as $key => [$label, $class]): $share = $stats['total'] > 0 ? (int) round($stats[$key] * 100 / $stats['total']) : 0; ?><div class="admin-distribution-row"><div><span><?= e($label) ?></span><strong><?= (int) $stats[$key] ?></strong></div><div class="admin-progress-track"><i class="<?= e($class) ?>" style="width:<?= $share ?>%"></i></div></div><?php endforeach; ?>
          </div></article></div>
        </section>
        <section class="row g-4 mb-4">
          <div class="col-lg-6"><article class="card admin-card h-100"><div class="card-body"><p class="admin-eyebrow mb-1">PRIORITÉS</p><h2 class="h5 mb-3">Tickets par priorité</h2><?php foreach ($priorityRows as $row): $width = (int) round((int) $row['total'] * 100 / $maxPriority); ?><div class="admin-horizontal-row"><span><?= e(ucfirst($row['priority'])) ?></span><div class="admin-progress-track"><i class="is-priority" style="width:<?= $width ?>%"></i></div><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div></article></div>
          <div class="col-lg-6"><article class="card admin-card h-100"><div class="card-body"><p class="admin-eyebrow mb-1">CATÉGORIES</p><h2 class="h5 mb-3">Tickets par catégorie</h2><?php foreach ($categoryRows as $row): $width = (int) round((int) $row['total'] * 100 / $maxCategory); ?><div class="admin-horizontal-row"><span><?= e($row['name']) ?></span><div class="admin-progress-track"><i class="is-category" style="width:<?= $width ?>%"></i></div><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div></article></div>
        </section>
        <section class="card admin-card mb-4"><div class="card-body"><div class="admin-section-heading mb-3"><div><p class="admin-eyebrow mb-1">ÉQUIPE</p><h2 class="h5 mb-0">Activité des techniciens</h2></div><a href="?action=team">Superviser l’équipe</a></div><div class="table-responsive"><table class="table admin-table align-middle mb-0"><thead><tr><th>Technicien</th><th>Tickets assignés</th><th>Ouverts</th><th>En cours</th><th>Résolus</th><th>Résolution</th></tr></thead><tbody><?php if (!$technicianStats): ?><tr><td colspan="6">Aucun technicien enregistré.</td></tr><?php endif; ?><?php foreach (array_slice($technicianStats, 0, 6) as $technician): ?><tr><td><?= e($technician['name']) ?></td><td><?= (int) $technician['total'] ?></td><td><?= (int) $technician['ouvert'] ?></td><td><?= (int) $technician['en_cours'] ?></td><td><?= (int) $technician['resolu'] ?></td><td><?= e((string) $technician['resolution_rate']) ?>%</td></tr><?php endforeach; ?></tbody></table></div></div></section>
        <section class="card admin-card"><div class="card-body"><div class="admin-section-heading mb-3"><div><p class="admin-eyebrow mb-1">AUDIT</p><h2 class="h5 mb-0">Activité récente</h2></div><a href="?action=activity">Journal complet</a></div><?php if (!$recentActivity): ?><p class="admin-empty">Aucune activité enregistrée.</p><?php else: ?><div class="admin-activity-list"><?php foreach ($recentActivity as $row): ?><article><span class="admin-activity-mark" aria-hidden="true">•</span><div><strong><?= e($row['action']) ?></strong><p><?= e($row['details'] ?? '') ?></p><small><?= e($row['name'] ?? 'Système') ?> · <?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></small></div></article><?php endforeach; ?></div><?php endif; ?></div></section>
        <?php $content = ob_get_clean();
    } else {
    ob_start(); ?>
    <div class="d-flex justify-content-between align-items-center mb-4"><h1>Tableau de bord</h1><a class="btn btn-primary" href="?action=new-ticket">Nouveau ticket</a></div>
    <form method="get" class="row g-2 align-items-end mb-4">
      <input type="hidden" name="action" value="dashboard">
      <div class="col-md-4"><label class="form-label" for="statsFrom">Du</label><input class="form-control" id="statsFrom" type="date" name="from" value="<?= e($from) ?>"></div>
      <div class="col-md-4"><label class="form-label" for="statsTo">Au</label><input class="form-control" id="statsTo" type="date" name="to" value="<?= e($to) ?>"></div>
      <div class="col-md-4"><button class="btn btn-outline-primary w-100">Filtrer les statistiques</button></div>
    </form>
    <div class="row g-3 mb-4">
      <?php foreach ([
          'total' => 'Total tickets',
          'ouvert' => 'Ouverts',
          'en_cours' => 'En cours',
          'en_attente' => 'En attente',
          'resolu' => 'Résolus',
          'annule' => 'Annulés',
          'urgent' => 'Urgents',
          'resolution_rate' => 'Taux de résolution (%)',
      ] as $key => $label): ?>
        <div class="col-sm-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body"><small><?= e($label) ?></small><strong><?= e((string) $stats[$key]) ?></strong></div></div></div>
      <?php endforeach; ?>
    </div>
    <div class="card card-body mb-4">
      <h2 class="h4">Répartition par statut</h2>
      <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Statut</th><th>Nombre</th></tr></thead><tbody>
      <?php foreach (['ouvert' => 'Ouvert', 'en_cours' => 'En cours', 'en_attente' => 'En attente', 'resolu' => 'Résolu', 'annule' => 'Annulé'] as $status => $label): ?>
        <tr><td><?= e($label) ?></td><td><?= (int) $stats['by_status'][$status] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </div>
    <div class="card card-body mb-4">
      <h2 class="h4">Évolution quotidienne des tickets créés</h2>
      <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Date</th><th>Total</th><th>Ouverts</th><th>En cours</th><th>En attente</th><th>Résolus</th><th>Annulés</th></tr></thead><tbody>
      <?php if (!$dailyStats): ?><tr><td colspan="7">Aucun ticket sur cette période.</td></tr><?php endif; ?>
      <?php foreach ($dailyStats as $day): ?><tr><td><?= e($day['day']) ?></td><td><?= (int) $day['total'] ?></td><td><?= (int) $day['ouvert'] ?></td><td><?= (int) $day['en_cours'] ?></td><td><?= (int) $day['en_attente'] ?></td><td><?= (int) $day['resolu'] ?></td><td><?= (int) $day['annule'] ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </div>
    <?php if ($user['role'] === 'admin'): ?>
    <div class="card card-body mb-4">
      <h2 class="h4">Statistiques par technicien</h2>
      <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Technicien</th><th>Total</th><th>Ouverts</th><th>En cours</th><th>En attente</th><th>Résolus</th><th>Annulés</th><th>Résolution (%)</th></tr></thead><tbody>
      <?php if (!$technicianStats): ?><tr><td colspan="8">Aucun technicien enregistré.</td></tr><?php endif; ?>
      <?php foreach ($technicianStats as $technician): ?><tr><td><?= e($technician['name']) ?></td><td><?= (int) $technician['total'] ?></td><td><?= (int) $technician['ouvert'] ?></td><td><?= (int) $technician['en_cours'] ?></td><td><?= (int) $technician['en_attente'] ?></td><td><?= (int) $technician['resolu'] ?></td><td><?= (int) $technician['annule'] ?></td><td><?= e((string) $technician['resolution_rate']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </div>
    <?php endif; ?>
    <a class="btn btn-outline-primary" href="?action=tickets">Consulter les tickets</a>
    <?php $content = ob_get_clean();
    }
} elseif ($action === 'tickets' && $user['role'] === 'employe') {
    $title = 'Mes tickets';
    $rawStatus = $queryString('status');
    $rawPriority = $queryString('priority');
    $rawSort = $queryString('sort', 'updated_desc');
    $status = in_array($rawStatus, ['ouvert', 'en_cours', 'en_attente', 'resolu', 'annule'], true) ? $rawStatus : '';
    $priority = in_array($rawPriority, ['faible', 'normale', 'élevée', 'urgente'], true) ? $rawPriority : '';
    $sort = in_array($rawSort, ['created_desc', 'created_asc', 'updated_desc'], true) ? $rawSort : 'updated_desc';
    $filters = [
        'q' => $queryString('q'),
        'status' => $status,
        'priority' => $priority,
        'category_id' => '',
        'technician_id' => '',
    ];
    $pageInput = filter_var($queryString('page', '1'), FILTER_VALIDATE_INT);
    $currentPage = $pageInput === false ? 1 : max(1, $pageInput);
    $result = Ticket::search($user, $filters, $currentPage, $sort);
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><p class="employee-eyebrow mb-1">Espace employé</p><h1 class="h2 mb-1">Mes tickets</h1><p class="text-muted mb-0"><?= (int) $result['total'] ?> demande(s) personnelle(s)</p></div>
      <a class="btn btn-primary" href="?action=new-ticket">Créer un ticket</a>
    </div>
    <form method="get" class="card employee-card mb-4">
      <div class="card-body">
        <input type="hidden" name="action" value="tickets">
        <div class="row g-3 align-items-end">
          <div class="col-lg-4"><label class="form-label" for="myTicketSearch">Rechercher</label><input class="form-control" id="myTicketSearch" name="q" placeholder="Sujet ou numéro du ticket" value="<?= e($filters['q']) ?>"></div>
          <div class="col-sm-6 col-lg-2"><label class="form-label" for="myTicketStatus">Statut</label><select class="form-select" id="myTicketStatus" name="status"><option value="">Tous les statuts</option><?php foreach (['ouvert' => 'Ouvert', 'en_cours' => 'En cours', 'en_attente' => 'En attente', 'resolu' => 'Résolu', 'annule' => 'Annulé'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-2"><label class="form-label" for="myTicketPriority">Priorité</label><select class="form-select" id="myTicketPriority" name="priority"><option value="">Toutes</option><?php foreach (['faible', 'normale', 'élevée', 'urgente'] as $value): ?><option value="<?= e($value) ?>" <?= $priority === $value ? 'selected' : '' ?>><?= e(ucfirst($value)) ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-2"><label class="form-label" for="myTicketSort">Trier par</label><select class="form-select" id="myTicketSort" name="sort"><option value="updated_desc" <?= $sort === 'updated_desc' ? 'selected' : '' ?>>Mise à jour récente</option><option value="created_desc" <?= $sort === 'created_desc' ? 'selected' : '' ?>>Création récente</option><option value="created_asc" <?= $sort === 'created_asc' ? 'selected' : '' ?>>Création ancienne</option></select></div>
          <div class="col-sm-6 col-lg-2 d-grid"><button class="btn btn-outline-primary">Filtrer</button></div>
        </div>
      </div>
    </form>
    <div class="card employee-card">
      <div class="table-responsive">
        <table class="table employee-table align-middle mb-0">
          <thead><tr><th>Ticket</th><th>Catégorie</th><th>Priorité</th><th>Statut</th><th>Technicien</th><th>Créé le</th><th>Mis à jour</th></tr></thead>
          <tbody>
          <?php if (!$result['items']): ?><tr><td colspan="7"><p class="employee-empty-state my-3">Aucun ticket ne correspond à ces filtres.</p></td></tr><?php endif; ?>
          <?php foreach ($result['items'] as $ticket): ?>
            <tr>
              <td><a class="employee-ticket-link" href="?action=ticket&id=<?= (int) $ticket['id'] ?>"><span class="d-block text-muted small">#<?= (int) $ticket['id'] ?></span><strong><?= e($ticket['title']) ?></strong></a></td>
              <td><?= e($ticket['category_name']) ?></td>
              <td><span class="employee-priority employee-priority-<?= e(match ($ticket['priority']) {'urgente' => 'urgent', 'élevée' => 'high', 'faible' => 'low', default => 'normal'}) ?>"><?= e(ucfirst($ticket['priority'])) ?></span></td>
              <td><span class="employee-status employee-status-<?= e($ticket['status']) ?>"><?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span></td>
              <td><?= e($ticket['technician_name'] ?? 'En attente d’affectation') ?></td>
              <td><?= e(date('d/m/Y', strtotime($ticket['created_at']))) ?></td>
              <td><?= e(date('d/m/Y', strtotime($ticket['updated_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php if ($result['pages'] > 1): ?>
      <nav class="mt-4" aria-label="Pagination de mes tickets"><ul class="pagination justify-content-center">
      <?php for ($page = 1; $page <= $result['pages']; $page++): ?>
        <li class="page-item <?= $currentPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action' => 'tickets', 'q' => $filters['q'], 'status' => $status, 'priority' => $priority, 'sort' => $sort, 'page' => $page])) ?>"><?= $page ?></a></li>
      <?php endfor; ?>
      </ul></nav>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'employee-search' && $user['role'] === 'employe') {
    $title = 'Recherche d’aide';
    $query = $queryString('q');
    $ticketFilters = ['q' => $query, 'status' => '', 'priority' => '', 'category_id' => '', 'technician_id' => ''];
    $ticketResults = $query === '' ? ['items' => [], 'total' => 0] : Ticket::search($user, $ticketFilters);
    $articles = $query === '' ? [] : Knowledge::search($query);
    ob_start(); ?>
    <div class="mb-4"><p class="employee-eyebrow mb-1">Centre d’aide</p><h1 class="h2">Résultats de recherche</h1></div>
    <form method="get" class="employee-search-card mb-4"><input type="hidden" name="action" value="employee-search"><label class="visually-hidden" for="employeeSearchAgain">Votre recherche</label><div class="input-group input-group-lg"><input class="form-control" id="employeeSearchAgain" name="q" value="<?= e($query) ?>" placeholder="Comment pouvons-nous vous aider ?"><button class="btn btn-primary">Rechercher</button></div></form>
    <section class="mb-4">
      <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h4 mb-0">Articles d’aide</h2><a href="?action=knowledge">Tout le centre d’aide</a></div>
      <?php if (!$articles): ?><p class="employee-empty-state">Aucun article trouvé. Vous pouvez aussi consulter vos tickets ci-dessous.</p><?php endif; ?>
      <div class="row g-3"><?php foreach ($articles as $article): ?><div class="col-md-6"><article class="card employee-card h-100"><div class="card-body"><div class="d-flex justify-content-between gap-2 mb-2"><h3 class="h5"><?= e($article['title']) ?></h3><?php if ($article['category_name']): ?><span class="badge text-bg-light align-self-start"><?= e($article['category_name']) ?></span><?php endif; ?></div><p class="employee-article-content mb-0"><?= nl2br(e($article['content'])) ?></p></div></article></div><?php endforeach; ?></div>
    </section>
    <section>
      <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h4 mb-0">Mes tickets correspondants</h2><a href="?action=tickets&q=<?= rawurlencode($query) ?>">Voir tous mes tickets</a></div>
      <?php if (!$ticketResults['items']): ?><p class="employee-empty-state">Aucun ticket personnel ne correspond à cette recherche.</p><?php else: ?>
        <div class="list-group"><?php foreach ($ticketResults['items'] as $ticket): ?><a class="list-group-item list-group-item-action" href="?action=ticket&id=<?= (int) $ticket['id'] ?>"><strong>#<?= (int) $ticket['id'] ?> · <?= e($ticket['title']) ?></strong><span class="d-block text-muted"><?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?> · <?= e($ticket['category_name']) ?></span></a><?php endforeach; ?></div>
      <?php endif; ?>
    </section>
    <?php $content = ob_get_clean();
} elseif ($action === 'technician-stats' && $user['role'] === 'technician') {
    $title = 'Mes statistiques';
    $from = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : date('Y-m-01');
    $to = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : date('Y-m-d');
    if (($from !== '' && !valid_date($from)) || ($to !== '' && !valid_date($to))
        || ($from !== '' && $to !== '' && $from > $to)) {
        flash('danger', 'La période sélectionnée est invalide.');
        $from = date('Y-m-01');
        $to = date('Y-m-d');
    }
    $technicianId = (int) $user['id'];
    $ticketStats = Ticket::technicianPersonalStats($technicianId, $from ?: null, $to ?: null);
    $interventionStats = Intervention::technicianStats($technicianId, $from ?: null, $to ?: null);
    $ticketDaily = Ticket::technicianDailyStats($technicianId, $from ?: null, $to ?: null);
    $dailyActivity = [];
    foreach ($ticketDaily as $day) {
        $dailyActivity[$day['day']] = ['tickets' => (int) $day['tickets'], 'resolved' => (int) $day['resolved']];
    }
    ksort($dailyActivity);
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
      <div><p class="technician-eyebrow mb-1">Mon activité</p><h1 class="h2 mb-1">Statistiques personnelles</h1><p class="text-muted mb-0">Les données affichées concernent uniquement votre activité de technicien.</p></div>
    </div>
    <form method="get" class="card technician-card mb-4"><div class="card-body"><input type="hidden" name="action" value="technician-stats"><div class="row g-3 align-items-end">
      <div class="col-sm-5"><label class="form-label" for="technicianStatsFrom">Du</label><input class="form-control" id="technicianStatsFrom" type="date" name="from" value="<?= e($from) ?>"></div>
      <div class="col-sm-5"><label class="form-label" for="technicianStatsTo">Au</label><input class="form-control" id="technicianStatsTo" type="date" name="to" value="<?= e($to) ?>"></div>
      <div class="col-sm-2"><button class="btn btn-primary w-100">Filtrer</button></div>
    </div></div></form>
    <div class="row g-3 mb-4">
      <div class="col-6 col-xl"><article class="card technician-stat-card h-100"><div class="card-body"><span>Tickets traités</span><strong><?= (int) $ticketStats['treated'] ?></strong></div></article></div>
      <div class="col-6 col-xl"><article class="card technician-stat-card technician-stat-resolved h-100"><div class="card-body"><span>Tickets résolus</span><strong><?= (int) $ticketStats['resolved'] ?></strong></div></article></div>
      <div class="col-6 col-xl"><article class="card technician-stat-card technician-stat-progress h-100"><div class="card-body"><span>Résolution moyenne</span><strong class="technician-stat-duration"><?= e($ticketStats['average_resolution_label']) ?></strong></div></article></div>
      <div class="col-6 col-xl"><article class="card technician-stat-card technician-stat-assigned h-100"><div class="card-body"><span>Interventions</span><strong><?= (int) $interventionStats['count'] ?></strong></div></article></div>
    </div>
    <section class="card technician-card"><div class="card-body"><h2 class="h4">Évolution de l’activité</h2><p class="text-muted">Tickets traités et résolus par jour.</p><div class="table-responsive"><table class="table technician-table align-middle mb-0"><thead><tr><th>Date</th><th>Tickets traités</th><th>Résolus</th></tr></thead><tbody>
      <?php if (!$dailyActivity): ?><tr><td colspan="3">Aucune activité enregistrée pour cette période.</td></tr><?php endif; ?>
      <?php foreach ($dailyActivity as $day => $activity): ?><tr><td><?= e(date('d/m/Y', strtotime($day))) ?></td><td><?= $activity['tickets'] ?></td><td><?= $activity['resolved'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div></section>
    <?php $content = ob_get_clean();
} elseif ($action === 'technician-ratings' && $user['role'] === 'technician') {
    $title = 'Mes évaluations';
    $technicianId = (int) $user['id'];
    $ratings = Rating::forTechnician($technicianId);
    $ratingSummary = Rating::averageForTechnician($technicianId);
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
      <div><p class="technician-eyebrow mb-1">Mon activité</p><h1 class="h2 mb-1">Mes évaluations</h1><p class="text-muted mb-0">Évaluations reçues sur vos tickets résolus.</p></div>
    </div>
    <section class="row g-3 mb-4" aria-label="Résumé de mes évaluations">
      <div class="col-sm-6"><article class="card technician-stat-card h-100"><div class="card-body"><span>Note moyenne</span><strong><?= $ratingSummary['average'] === null ? '—' : e(number_format((float) $ratingSummary['average'], 2, ',', ' ')) ?></strong></div></article></div>
      <div class="col-sm-6"><article class="card technician-stat-card h-100"><div class="card-body"><span>Évaluations reçues</span><strong><?= (int) $ratingSummary['total'] ?></strong></div></article></div>
    </section>
    <section class="card technician-card"><div class="table-responsive"><table class="table technician-table align-middle mb-0">
      <thead><tr><th>Date</th><th>Note</th><th>Ticket</th><th>Employé</th><th>Commentaire</th></tr></thead>
      <tbody>
      <?php if (!$ratings): ?><tr><td colspan="5"><p class="technician-empty-state my-3">Aucune évaluation reçue.</p></td></tr><?php endif; ?>
      <?php foreach ($ratings as $rating): ?><tr>
        <td><?= e(date('d/m/Y H:i', strtotime($rating['created_at']))) ?></td>
        <td><?= (int) $rating['rating'] ?>/5</td>
        <td><a href="?action=ticket&id=<?= (int) $rating['ticket_id'] ?>">#<?= (int) $rating['ticket_id'] ?> · <?= e($rating['ticket_title']) ?></a></td>
        <td><?= e($rating['employee_name']) ?></td>
        <td><?= $rating['comment'] === null || $rating['comment'] === '' ? '—' : nl2br(e($rating['comment'])) ?></td>
      </tr><?php endforeach; ?>
      </tbody>
    </table></div></section>
    <?php $content = ob_get_clean();
} elseif (in_array($action, ['tickets', 'my-tickets'], true) && $user['role'] === 'technician') {
    $myTickets = $action === 'my-tickets';
    $listAction = $myTickets ? 'my-tickets' : 'tickets';
    $title = $myTickets ? 'Mes tickets' : 'Tous les tickets';
    $raw = static fn (string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    $filters = ['q' => $raw('q'), 'status' => $raw('status'), 'priority' => $raw('priority'), 'category_id' => $raw('category_id'), 'technician_id' => ''];
    $statuses = ['ouvert', 'en_cours', 'en_attente', 'resolu', 'annule'];
    $priorities = ['faible', 'normale', 'élevée', 'urgente'];
    if (!in_array($filters['status'], ['', ...$statuses], true)) $filters['status'] = '';
    if (!in_array($filters['priority'], ['', ...$priorities], true)) $filters['priority'] = '';
    $categoryId = filter_var($filters['category_id'], FILTER_VALIDATE_INT);
    $filters['category_id'] = $categoryId !== false && $categoryId > 0 ? (string) $categoryId : '';
    $sort = $raw('sort');
    if (!in_array($sort, ['updated_desc', 'created_desc', 'created_asc'], true)) $sort = 'updated_desc';
    $currentPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $result = Ticket::search($user, $filters, $currentPage, $sort, $myTickets);
    $categories = Category::all();
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
      <div><p class="technician-eyebrow mb-1">File d’intervention</p><h1 class="h2 mb-1"><?= $myTickets ? 'Mes tickets' : 'Tous les tickets' ?></h1><p class="text-muted mb-0"><?= (int) $result['total'] ?> ticket(s) <?= $myTickets ? 'pris en charge par vous' : 'dans l’application' ?>.</p></div>
      <div class="d-flex gap-2"><a class="btn btn-outline-primary" href="?action=technician-stats">Mes statistiques</a><a class="btn btn-primary" href="?action=interventions">Interventions</a></div>
    </div>
    <nav class="nav nav-pills mb-3" aria-label="Listes de tickets"><a class="nav-link <?= !$myTickets ? 'active' : '' ?>" href="?action=tickets">Tous les tickets</a><a class="nav-link <?= $myTickets ? 'active' : '' ?>" href="?action=my-tickets">Mes tickets</a></nav>
    <form method="get" class="card technician-card mb-4"><div class="card-body"><input type="hidden" name="action" value="<?= e($listAction) ?>"><div class="row g-3 align-items-end">
      <div class="col-md-6 col-xl-3"><label class="form-label" for="technicianTicketQuery">Recherche</label><input class="form-control" id="technicianTicketQuery" name="q" value="<?= e($filters['q']) ?>" placeholder="Numéro ou sujet"></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="technicianTicketStatus">Statut</label><select class="form-select" id="technicianTicketStatus" name="status"><option value="">Tous</option><?php foreach ($statuses as $status): ?><option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $status))) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="technicianTicketPriority">Priorité</label><select class="form-select" id="technicianTicketPriority" name="priority"><option value="">Toutes</option><?php foreach ($priorities as $priority): ?><option value="<?= e($priority) ?>" <?= $filters['priority'] === $priority ? 'selected' : '' ?>><?= e(ucfirst($priority)) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="technicianTicketCategory">Catégorie</label><select class="form-select" id="technicianTicketCategory" name="category_id"><option value="">Toutes</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= $filters['category_id'] === (string) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="technicianTicketSort">Tri par date</label><select class="form-select" id="technicianTicketSort" name="sort"><option value="updated_desc" <?= $sort === 'updated_desc' ? 'selected' : '' ?>>Mise à jour récente</option><option value="created_desc" <?= $sort === 'created_desc' ? 'selected' : '' ?>>Création récente</option><option value="created_asc" <?= $sort === 'created_asc' ? 'selected' : '' ?>>Plus ancien</option></select></div>
      <div class="col-sm-6 col-xl-1 d-grid"><button class="btn btn-primary">Filtrer</button></div>
    </div></div></form>
    <section class="card technician-card"><div class="table-responsive"><table class="table technician-table align-middle mb-0">
      <thead><tr><th>Ticket</th><th>Demandeur</th><th>Priorité</th><th>Statut</th><th>Assigné à</th><th>Ancienneté</th><th>Créé le</th><th></th></tr></thead>
      <tbody><?php if (!$result['items']): ?><tr><td colspan="8"><p class="technician-empty-state my-3">Aucun ticket ne correspond à ces filtres.</p></td></tr><?php endif; ?>
      <?php foreach ($result['items'] as $ticket): $ageDays = max(0, (int) floor((time() - strtotime($ticket['created_at'])) / 86400)); ?>
        <tr><td><a class="technician-ticket-link" href="?action=ticket&id=<?= (int) $ticket['id'] ?>"><span class="d-block text-muted small">#<?= (int) $ticket['id'] ?> · <?= e($ticket['category_name']) ?></span><strong><?= e($ticket['title']) ?></strong></a></td><td><?= e($ticket['creator_name']) ?></td><td><span class="technician-priority technician-priority-<?= e(match ($ticket['priority']) {'urgente' => 'urgent', 'élevée' => 'high', 'faible' => 'low', default => 'normal'}) ?>"><?= e(ucfirst($ticket['priority'])) ?></span></td><td><span class="technician-status technician-status-<?= e($ticket['status']) ?>"><?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span></td><td><?= e($ticket['technician_name'] ?? 'À prendre en charge') ?></td><td><?= $ageDays ?> j</td><td><time datetime="<?= e(date('c', strtotime($ticket['created_at']))) ?>"><?= e(date('d/m/Y', strtotime($ticket['created_at']))) ?></time></td><td><a class="btn btn-sm btn-outline-primary" href="?action=ticket&id=<?= (int) $ticket['id'] ?>">Ouvrir</a></td></tr>
      <?php endforeach; ?></tbody>
    </table></div></section>
    <?php if ($result['pages'] > 1): ?><nav class="mt-4" aria-label="Pagination des tickets"><ul class="pagination justify-content-center"><?php for ($page = 1; $page <= $result['pages']; $page++): ?><li class="page-item <?= $currentPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action' => $listAction, ...$filters, 'sort' => $sort, 'page' => $page])) ?>"><?= $page ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif (in_array($action, ['tickets', 'my-tickets'], true) && $user['role'] === 'admin') {
    $myTickets = $action === 'my-tickets';
    $listAction = $myTickets ? 'my-tickets' : 'tickets';
    $title = $myTickets ? 'Mes tickets' : 'Supervision des tickets';
    $rawFilter = static fn (string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    $filters = [
        'q' => $rawFilter('q'),
        'status' => $rawFilter('status'),
        'priority' => $rawFilter('priority'),
        'category_id' => $rawFilter('category_id'),
        'technician_id' => $rawFilter('technician_id'),
        'user_id' => $rawFilter('user_id'),
        'from' => $rawFilter('from'),
        'to' => $rawFilter('to'),
        'unassigned' => $rawFilter('unassigned'),
        'overdue' => $rawFilter('overdue'),
    ];
    if (!in_array($filters['status'], ['', 'ouvert', 'en_cours', 'en_attente', 'resolu', 'annule'], true)) $filters['status'] = '';
    if (!in_array($filters['priority'], ['', 'faible', 'normale', 'élevée', 'urgente'], true)) $filters['priority'] = '';
    foreach (['category_id', 'technician_id', 'user_id'] as $key) {
        $validated = filter_var($filters[$key], FILTER_VALIDATE_INT);
        $filters[$key] = $validated !== false && $validated > 0 ? (string) $validated : '';
    }
    if (!in_array($filters['unassigned'], ['', '1'], true)) $filters['unassigned'] = '';
    if (!in_array($filters['overdue'], ['', '1'], true)) $filters['overdue'] = '';
    if (($filters['from'] !== '' && !valid_date($filters['from'])) || ($filters['to'] !== '' && !valid_date($filters['to'])) || ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to'])) {
        flash('danger', 'La période sélectionnée est invalide.');
        $filters['from'] = '';
        $filters['to'] = '';
    }
    $where = ['t.deleted_at IS NULL'];
    $parameters = [];
    if ($filters['q'] !== '') {
        $where[] = '(t.title LIKE :query OR CAST(t.id AS CHAR)=:ticket_number)';
        $parameters['query'] = '%' . $filters['q'] . '%';
        $parameters['ticket_number'] = $filters['q'];
    }
    foreach (['status', 'priority', 'category_id', 'technician_id', 'user_id'] as $field) {
        if ($myTickets && $field === 'technician_id') continue;
        if ($filters[$field] !== '') {
            $where[] = 't.' . $field . '=:' . $field;
            $parameters[$field] = $filters[$field];
        }
    }
    if ($myTickets) {
        $where[] = 't.technician_id=:current_admin_id';
        $parameters['current_admin_id'] = (int) $user['id'];
    }
    if ($filters['unassigned'] === '1') $where[] = 't.technician_id IS NULL';
    if ($filters['from'] !== '') {
        $where[] = 't.created_at>=:date_from';
        $parameters['date_from'] = $filters['from'] . ' 00:00:00';
    }
    if ($filters['to'] !== '') {
        $where[] = 't.created_at<DATE_ADD(:date_to, INTERVAL 1 DAY)';
        $parameters['date_to'] = $filters['to'] . ' 00:00:00';
    }
    $slaOverdueExpression = "t.status IN ('ouvert','en_cours','en_attente') AND (
            DATE_ADD(t.created_at, INTERVAL sla.resolution_minutes MINUTE)<NOW()
            OR (NOT EXISTS (SELECT 1 FROM comments c JOIN users responder ON responder.id=c.user_id
                    WHERE c.ticket_id=t.id AND c.is_internal=0 AND responder.role IN ('technician','admin')
                      AND c.created_at<=DATE_ADD(t.created_at, INTERVAL sla.first_response_minutes MINUTE)
                ) AND DATE_ADD(t.created_at, INTERVAL sla.first_response_minutes MINUTE)<NOW()
            ))";
    if ($filters['overdue'] === '1') {
        $where[] = $slaOverdueExpression;
    }
    $pdo = \App\Database::connection();
    $baseFrom = ' FROM tickets t JOIN categories c ON c.id=t.category_id JOIN users employee ON employee.id=t.user_id LEFT JOIN users tech ON tech.id=t.technician_id LEFT JOIN sla_settings sla ON sla.priority=t.priority WHERE ' . implode(' AND ', $where);
    $count = $pdo->prepare('SELECT COUNT(*)' . $baseFrom);
    $count->execute($parameters);
    $ticketCount = (int) $count->fetchColumn();
    $ticketPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $ticketPages = max(1, (int) ceil($ticketCount / 20));
    $ticketPage = min($ticketPage, $ticketPages);
    $statement = $pdo->prepare(
        'SELECT t.id,t.title,t.status,t.priority,t.created_at,t.updated_at,employee.name employee_name,tech.name technician_name,c.name category_name,
                (' . $slaOverdueExpression . ') sla_overdue' .
        $baseFrom . ' ORDER BY t.created_at DESC,t.id DESC LIMIT 20 OFFSET ' . (($ticketPage - 1) * 20)
    );
    $statement->execute($parameters);
    $adminTickets = $statement->fetchAll();
    $adminCategories = Category::all();
    $adminTechnicians = $pdo->query("SELECT id,name FROM users WHERE role='technician' ORDER BY name")->fetchAll();
    $employees = $pdo->query("SELECT id,name FROM users WHERE role='employe' ORDER BY name")->fetchAll();
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">SUPERVISION</p><h1 class="h2 mb-1"><?= $myTickets ? 'Mes tickets' : 'Tous les tickets' ?></h1><p class="text-muted mb-0"><?= $ticketCount ?> ticket(s) <?= $myTickets ? 'pris en charge par vous' : 'correspondant aux filtres' ?>.</p></div><?php if (!$myTickets): ?><a class="btn btn-outline-primary" href="?action=trash">Ouvrir la corbeille</a><?php endif; ?></div>
    <nav class="nav nav-pills mb-3" aria-label="Listes de tickets"><a class="nav-link <?= !$myTickets ? 'active' : '' ?>" href="?action=tickets">Tous les tickets</a><a class="nav-link <?= $myTickets ? 'active' : '' ?>" href="?action=my-tickets">Mes tickets</a></nav>
    <form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="<?= e($listAction) ?>"><div class="row g-3 align-items-end">
      <div class="col-md-6 col-xl-3"><label class="form-label" for="adminTicketSearch">Recherche</label><input class="form-control" id="adminTicketSearch" name="q" value="<?= e($filters['q']) ?>" placeholder="Sujet ou numéro"></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="adminTicketStatus">Statut</label><select class="form-select" id="adminTicketStatus" name="status"><option value="">Tous</option><?php foreach (['ouvert','en_cours','en_attente','resolu','annule'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_',' ',$value))) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="adminTicketPriority">Priorité</label><select class="form-select" id="adminTicketPriority" name="priority"><option value="">Toutes</option><?php foreach (['faible','normale','élevée','urgente'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['priority'] === $value ? 'selected' : '' ?>><?= e(ucfirst($value)) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="adminTicketCategory">Catégorie</label><select class="form-select" id="adminTicketCategory" name="category_id"><option value="">Toutes</option><?php foreach ($adminCategories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= $filters['category_id'] === (string) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
      <?php if (!$myTickets): ?><div class="col-sm-6 col-xl-3"><label class="form-label" for="adminTicketTechnician">Technicien</label><select class="form-select" id="adminTicketTechnician" name="technician_id"><option value="">Tous</option><?php foreach ($adminTechnicians as $technician): ?><option value="<?= (int) $technician['id'] ?>" <?= $filters['technician_id'] === (string) $technician['id'] ? 'selected' : '' ?>><?= e($technician['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="col-sm-6 col-xl-3"><label class="form-label" for="adminTicketEmployee">Employé</label><select class="form-select" id="adminTicketEmployee" name="user_id"><option value="">Tous</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= $filters['user_id'] === (string) $employee['id'] ? 'selected' : '' ?>><?= e($employee['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="adminTicketFrom">Créé du</label><input class="form-control" id="adminTicketFrom" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="col-sm-6 col-xl-2"><label class="form-label" for="adminTicketTo">Au</label><input class="form-control" id="adminTicketTo" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
      <div class="col-sm-6 col-xl-2"><div class="form-check mb-2"><input class="form-check-input" id="unassignedTickets" type="checkbox" name="unassigned" value="1" <?= $filters['unassigned'] === '1' ? 'checked' : '' ?>><label class="form-check-label" for="unassignedTickets">Non assignés</label></div><div class="form-check"><input class="form-check-input" id="overdueTickets" type="checkbox" name="overdue" value="1" <?= $filters['overdue'] === '1' ? 'checked' : '' ?>><label class="form-check-label" for="overdueTickets">SLA en retard</label></div></div>
      <div class="col-sm-6 col-xl-1"><button class="btn btn-primary w-100">Filtrer</button></div>
    </div></div></form>
    <section class="card admin-card"><div class="table-responsive"><table class="table admin-table align-middle mb-0"><thead><tr><th>Ticket</th><th>Demandeur</th><th>Technicien</th><th>Catégorie</th><th>Priorité</th><th>Statut</th><th>Créé</th><th>Mis à jour</th><th>SLA</th><th></th></tr></thead><tbody>
      <?php if (!$adminTickets): ?><tr><td colspan="10" class="admin-empty">Aucun ticket trouvé.</td></tr><?php endif; ?>
      <?php foreach ($adminTickets as $ticket): ?><tr><td><a href="?action=ticket&id=<?= (int) $ticket['id'] ?>"><strong>#<?= (int) $ticket['id'] ?> · <?= e($ticket['title']) ?></strong></a></td><td><?= e($ticket['employee_name']) ?></td><td><?= e($ticket['technician_name'] ?? 'Non assigné') ?></td><td><?= e($ticket['category_name']) ?></td><td><?= e(ucfirst($ticket['priority'])) ?></td><td><span class="admin-status admin-status-<?= e($ticket['status']) ?>"><?= e(ucfirst(str_replace('_',' ',$ticket['status']))) ?></span></td><td><?= e(date('d/m/Y', strtotime($ticket['created_at']))) ?></td><td><?= e(date('d/m/Y', strtotime($ticket['updated_at']))) ?></td><td><?php if ($ticket['sla_overdue']): ?><span class="admin-status admin-status-overdue">En retard</span><?php else: ?>À jour<?php endif; ?></td><td><a class="btn btn-sm btn-outline-primary" href="?action=ticket&id=<?= (int) $ticket['id'] ?>">Ouvrir</a></td></tr><?php endforeach; ?>
    </tbody></table></div></section>
    <?php if ($ticketPages > 1): ?><nav class="mt-4" aria-label="Pagination des tickets"><ul class="pagination justify-content-center"><?php for ($page = 1; $page <= $ticketPages; $page++): ?><li class="page-item <?= $ticketPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action' => $listAction, ...$filters, 'page' => $page])) ?>"><?= $page ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'tickets') {
    $title = 'Tickets';
    $filters = ['q'=>trim($_GET['q'] ?? ''),'status'=>$_GET['status'] ?? '','priority'=>$_GET['priority'] ?? '','category_id'=>$_GET['category_id'] ?? '','technician_id'=>$_GET['technician_id'] ?? ''];
    $result = Ticket::search($user, $filters, max(1, (int) ($_GET['page'] ?? 1)));
    ob_start();
    echo '<div class="d-flex justify-content-between mb-4"><h1>Tickets</h1>';
    if ($user['role']==='admin') echo '<a class="btn btn-outline-secondary" href="?action=trash">Corbeille</a>';
    echo '</div>';
    ?>
    <form class="row g-2 mb-4">
      <input type="hidden" name="action" value="tickets">
      <div class="col-md-4"><input class="form-control" name="q" placeholder="Titre ou identifiant" value="<?= e($filters['q']) ?>"></div>
      <div class="col-md-2"><select class="form-select" name="status"><option value="">Tous les statuts</option><?php foreach(['ouvert','en_cours','en_attente','resolu'] as $v): ?><option <?= $filters['status']===$v?'selected':'' ?> value="<?= $v ?>"><?= ucfirst(str_replace('_',' ',$v)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-2"><select class="form-select" name="priority"><option value="">Toutes priorités</option><?php foreach(['faible','normale','élevée','urgente'] as $v): ?><option <?= $filters['priority']===$v?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
      <div class="col-md-2"><button class="btn btn-outline-primary w-100">Filtrer</button></div>
    </form>
    <div class="table-responsive"><table class="table table-hover align-middle">
      <thead><tr><th>#</th><th>Titre</th><th>Catégorie</th><th>Priorité</th><th>Statut</th><th>Technicien</th><?php if($user['role']==='admin'): ?><th>Action</th><?php endif; ?></tr></thead>
      <tbody><?php foreach($result['items'] as $ticket): ?><tr>
        <td><?= $ticket['id'] ?></td><td><a href="?action=ticket&id=<?= $ticket['id'] ?>"><?= e($ticket['title']) ?></a></td>
        <td><?= e($ticket['category_name']) ?></td><td><?= e($ticket['priority']) ?></td>
        <td><span class="badge text-bg-secondary"><?= e(str_replace('_',' ',$ticket['status'])) ?></span></td>
        <td><?= e($ticket['technician_name'] ?? 'Non attribué') ?></td>
        <?php if($user['role']==='admin'): ?><td><form method="post" onsubmit="return confirm('Placer ce ticket dans la corbeille ? Ses données associées seront conservées.')">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>">
          <button class="btn btn-sm btn-danger">Supprimer</button>
        </form></td><?php endif; ?>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'trash' && $user['role'] === 'admin') {
    $title = 'Corbeille'; $tickets = Ticket::trash();
    ob_start(); ?>
    <div class="d-flex justify-content-between mb-4"><h1>Corbeille</h1><a class="btn btn-outline-primary" href="?action=tickets">Retour aux tickets</a></div>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>#</th><th>Titre</th><th>Créateur</th><th>Supprimé le</th><th>Action</th></tr></thead><tbody>
    <?php foreach($tickets as $ticket): ?><tr><td><?= $ticket['id'] ?></td><td><?= e($ticket['title']) ?></td><td><?= e($ticket['creator_name']) ?></td><td><?= e($ticket['deleted_at']) ?></td>
    <td><form method="post" onsubmit="return confirm('Restaurer ce ticket ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><button class="btn btn-sm btn-success">Restaurer</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'my-assets' && $user['role'] === 'employe') {
    $title = 'Mon matériel';
    $assignedAssets = Asset::isInstalled()
        ? Asset::assignedToUser((int) $user['id'])
        : [];
    ob_start(); ?>
    <div class="mb-4"><p class="employee-eyebrow mb-1">Mon espace</p><h1 class="h2 mb-1">Mon matériel</h1><p class="text-muted mb-0">Les équipements qui vous sont attribués.</p></div>
    <?php if (!$assignedAssets): ?><p class="employee-empty-state">Aucun équipement ne vous est actuellement attribué.</p>
    <?php else: ?><div class="row g-3">
      <?php foreach ($assignedAssets as $asset): ?>
        <div class="col-md-6"><article class="card employee-card h-100"><div class="card-body">
          <h2 class="h5 mb-3"><?= e($asset['name']) ?></h2>
          <dl class="row mb-0">
            <dt class="col-sm-5">Catégorie</dt><dd class="col-sm-7"><?= e(Asset::categories()[$asset['category']] ?? $asset['category']) ?></dd>
            <?php if ($asset['brand'] || $asset['model']): ?><dt class="col-sm-5">Marque et modèle</dt><dd class="col-sm-7"><?= e(trim(($asset['brand'] ?? '') . ' ' . ($asset['model'] ?? ''))) ?></dd><?php endif; ?>
            <?php if ($asset['inventory_number']): ?><dt class="col-sm-5">N° d’inventaire</dt><dd class="col-sm-7"><?= e($asset['inventory_number']) ?></dd><?php endif; ?>
            <dt class="col-sm-5">État</dt><dd class="col-sm-7"><?= e(Asset::statuses()[$asset['status']] ?? $asset['status']) ?></dd>
          </dl>
        </div></article></div>
      <?php endforeach; ?>
    </div><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'new-ticket' && $user['role'] === 'employe') {
    $title = 'Créer une demande';
    $categories = Category::all();
    ob_start(); ?>
    <div class="mb-4"><p class="employee-eyebrow mb-1">Espace employé</p><h1 class="h2 mb-2">Créer une demande de support</h1><p class="text-muted mb-0">Décrivez votre problème pour que notre équipe puisse vous aider au plus vite.</p></div>
    <form method="post" class="card employee-card">
      <div class="card-body p-lg-4">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create-ticket">
        <div class="employee-form-step"><span>1</span><div><h2 class="h5 mb-1">Type de problème</h2><p class="text-muted mb-3">Donnez un titre clair et choisissez la catégorie correspondante.</p></div></div>
        <div class="row g-3 mb-4">
          <div class="col-md-8"><label class="form-label" for="ticketTitle">Sujet du problème</label><input class="form-control" id="ticketTitle" name="title" maxlength="180" required placeholder="Ex. : Impossible de se connecter au Wi-Fi"></div>
          <div class="col-md-4"><label class="form-label" for="ticketCategory">Catégorie du problème</label><select class="form-select" id="ticketCategory" name="category_id" required><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label" for="equipmentType">Type de matériel concerné</label><select class="form-select" id="equipmentType" name="equipment_type"><option value="none">Non concerné / je ne sais pas</option><?php foreach (Asset::categories() as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="employee-form-step"><span>2</span><div><h2 class="h5 mb-1">Description détaillée</h2><p class="text-muted mb-3">Indiquez ce que vous faisiez, le message d’erreur éventuel et les étapes déjà essayées.</p></div></div>
        <div class="mb-3"><label class="form-label" for="ticketDescription">Description</label><textarea class="form-control" id="ticketDescription" name="description" rows="6" maxlength="8000" required placeholder="Décrivez le problème et son impact sur votre travail…"></textarea></div>
        <div class="mb-4"><label class="form-label" for="ticketDetails">Autres précisions <span class="text-muted">(facultatif)</span></label><textarea class="form-control" id="ticketDetails" name="additional_details" rows="3" maxlength="5000" placeholder="Ajoutez une information utile si besoin."></textarea></div>
        <div class="d-flex flex-wrap gap-2 justify-content-between border-top pt-3">
          <a class="btn btn-outline-secondary" href="?action=tickets">Annuler</a>
          <button class="btn btn-primary px-4">Envoyer la demande</button>
        </div>
      </div>
    </form>
    <?php $content = ob_get_clean();
} elseif ($action === 'new-ticket') {
    $title = 'Nouveau ticket'; $categories = Category::all();
    ob_start(); ?><h1 class="mb-4">Créer un ticket</h1><form method="post" class="card card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create-ticket"><label class="form-label">Titre</label><input class="form-control mb-3" name="title" required><label class="form-label">Description</label><textarea class="form-control mb-3" name="description" rows="5" required></textarea><label class="form-label">Catégorie</label><select class="form-select mb-3" name="category_id" required><?php foreach($categories as $category): ?><option value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><label class="form-label">Priorité</label><select class="form-select mb-3" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option><?= $priority ?></option><?php endforeach; ?></select><button class="btn btn-primary">Créer le ticket</button></form><?php $content = ob_get_clean();
} elseif ($action === 'users' && $user['role'] === 'admin') {
    $title = 'Utilisateurs';
    $searchUsers = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $roleFilter = is_string($_GET['role'] ?? null) ? $_GET['role'] : '';
    if (!in_array($roleFilter, ['', 'employe', 'technician', 'admin'], true)) $roleFilter = '';
    $activeFilter = is_string($_GET['active'] ?? null) ? $_GET['active'] : '';
    if (!in_array($activeFilter, ['', '0', '1'], true)) $activeFilter = '';
    $userSort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'name';
    if (!in_array($userSort, ['name', 'created_at'], true)) $userSort = 'name';
    $userPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $userWhere = [];
    $userParams = [];
    if ($searchUsers !== '') {
        $userWhere[] = '(name LIKE :user_name OR email LIKE :user_email)';
        $userParams['user_name'] = '%' . $searchUsers . '%';
        $userParams['user_email'] = '%' . $searchUsers . '%';
    }
    if ($roleFilter !== '') {
        $userWhere[] = 'role=:role';
        $userParams['role'] = $roleFilter;
    }
    if ($activeFilter !== '') {
        $userWhere[] = 'is_active=:active';
        $userParams['active'] = $activeFilter;
    }
    $userWhereSql = $userWhere ? ' WHERE ' . implode(' AND ', $userWhere) : '';
    $pdo = \App\Database::connection();
    $userCountStatement = $pdo->prepare('SELECT COUNT(*) FROM users' . $userWhereSql);
    $userCountStatement->execute($userParams);
    $usersTotal = (int) $userCountStatement->fetchColumn();
    $usersPages = max(1, (int) ceil($usersTotal / 20));
    $userPage = min($userPage, $usersPages);
    $usersStatement = $pdo->prepare('SELECT id,name,email,role,is_active,created_at FROM users' . $userWhereSql . ' ORDER BY ' . ($userSort === 'created_at' ? 'created_at DESC,id DESC' : 'name ASC,id ASC') . ' LIMIT 20 OFFSET ' . (($userPage - 1) * 20));
    $usersStatement->execute($userParams);
    $users = $usersStatement->fetchAll();
    $editUser = isset($_GET['edit']) ? User::find((int) $_GET['edit']) : null;
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">GESTION DES ACCÈS</p><h1 class="h2 mb-1">Utilisateurs</h1><p class="text-muted mb-0"><?= $usersTotal ?> compte(s) · les mots de passe ne sont jamais affichés.</p></div></div>
    <form method="post" class="card card-body mb-4">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $editUser ? 'update-user' : 'create-user' ?>">
      <?php if($editUser): ?><input type="hidden" name="id" value="<?= $editUser['id'] ?>"><?php endif; ?>
      <div class="row g-2">
        <input class="form-control col" name="name" placeholder="Nom" value="<?= e($editUser['name'] ?? '') ?>" required>
        <input class="form-control col" type="email" name="email" placeholder="Email" value="<?= e($editUser['email'] ?? '') ?>" required>
        <?php if(!$editUser): ?><input class="form-control col" type="password" name="password" placeholder="Mot de passe" minlength="8" required><?php endif; ?>
        <select class="form-select col" name="role">
          <option value="employe" <?= ($editUser['role'] ?? '')==='employe'?'selected':'' ?>>Employé</option>
          <option value="technician" <?= ($editUser['role'] ?? '')==='technician'?'selected':'' ?>>Technicien</option>
          <option value="admin" <?= ($editUser['role'] ?? '')==='admin'?'selected':'' ?>>Administrateur</option>
        </select>
        <button class="btn <?= $editUser?'btn-primary':'btn-success' ?> col"><?= $editUser?'Modifier':'Créer' ?></button>
        <?php if($editUser): ?><a class="btn btn-outline-secondary col" href="?action=users">Annuler</a><?php endif; ?>
      </div>
    </form>
    <form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="users"><div class="row g-3 align-items-end"><div class="col-md-5"><label class="form-label" for="userSearch">Recherche</label><input class="form-control" id="userSearch" name="q" value="<?= e($searchUsers) ?>" placeholder="Nom ou adresse e-mail"></div><div class="col-sm-6 col-md-3"><label class="form-label" for="userRole">Rôle</label><select class="form-select" id="userRole" name="role"><option value="">Tous les rôles</option><?php foreach (['employe' => 'Employé', 'technician' => 'Technicien', 'admin' => 'Administrateur'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $roleFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div class="col-sm-6 col-md-2"><label class="form-label" for="userActive">Compte</label><select class="form-select" id="userActive" name="active"><option value="">Tous</option><option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Actif</option><option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Désactivé</option></select></div><div class="col-md-2"><button class="btn btn-primary w-100">Filtrer</button></div><div class="col-md-3"><label class="form-label" for="userSort">Tri</label><select class="form-select" id="userSort" name="sort"><option value="name" <?= $userSort === 'name' ? 'selected' : '' ?>>Nom</option><option value="created_at" <?= $userSort === 'created_at' ? 'selected' : '' ?>>Création récente</option></select></div></div></div></form>
    <section class="card admin-card"><div class="table-responsive"><table class="table admin-table align-middle mb-0">
      <thead><tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Statut</th><th>Actions</th></tr></thead>
      <tbody><?php if (!$users): ?><tr><td colspan="5" class="admin-empty">Aucun utilisateur ne correspond à ces filtres.</td></tr><?php endif; ?><?php foreach($users as $account): ?>
      <tr><td><?= e($account['name']) ?></td><td><?= e($account['email']) ?></td><td><?= e($account['role']) ?></td>
      <td><span class="badge <?= $account['is_active']?'text-bg-success':'text-bg-secondary' ?>"><?= $account['is_active']?'Actif':'Désactivé' ?></span></td>
      <td class="d-flex gap-2"><a class="btn btn-sm btn-primary" href="?action=users&edit=<?= $account['id'] ?>">Modifier</a>
      <form method="post" onsubmit="return confirm('Confirmer cette modification du compte ?')">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle-user">
        <input type="hidden" name="id" value="<?= $account['id'] ?>"><input type="hidden" name="active" value="<?= $account['is_active']?0:1 ?>">
        <button class="btn btn-sm <?= $account['is_active']?'btn-warning':'btn-success' ?>"><?= $account['is_active']?'Désactiver':'Réactiver' ?></button>
      </form></td></tr>
      <?php endforeach; ?></tbody>
    </table></div></section>
    <?php if ($usersPages > 1): ?><nav class="mt-4" aria-label="Pagination des utilisateurs"><ul class="pagination justify-content-center"><?php for ($page = 1; $page <= $usersPages; $page++): ?><li class="page-item <?= $userPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action'=>'users','q'=>$searchUsers,'role'=>$roleFilter,'active'=>$activeFilter,'sort'=>$userSort,'page'=>$page])) ?>"><?= $page ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'categories' && $user['role'] === 'admin') {
    $title = 'Catégories'; $categories = Category::all();
    ob_start(); ?>
    <h1 class="mb-4">Catégories</h1><form method="post" class="card card-body mb-4"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create-category"><input class="form-control mb-2" name="name" placeholder="Nom" required><textarea class="form-control mb-2" name="description" placeholder="Description"></textarea><button class="btn btn-primary">Créer</button></form>
    <div class="list-group"><?php foreach($categories as $category): ?><div class="list-group-item"><form method="post" class="row g-2"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="edit-category"><input type="hidden" name="id" value="<?= $category['id'] ?>"><div class="col-md-3"><input class="form-control" name="name" value="<?= e($category['name']) ?>" required></div><div class="col-md-6"><input class="form-control" name="description" value="<?= e($category['description']) ?>"></div><div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary">Modifier</button></form><form method="post" onsubmit="return confirm('Supprimer cette catégorie ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete-category"><input type="hidden" name="id" value="<?= $category['id'] ?>"><button class="btn btn-sm btn-danger">Supprimer</button></form></div></div><?php endforeach; ?></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'interventions') {
    $title = $user['role'] === 'admin' ? 'Interventions globales' : 'Interventions';
    $interventionFilters = [
        'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
        'technician_id' => is_string($_GET['technician_id'] ?? null) ? trim($_GET['technician_id']) : '',
        'from' => is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '',
        'to' => is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '',
    ];
    $interventionTechnicianId = filter_var($interventionFilters['technician_id'], FILTER_VALIDATE_INT);
    $interventionFilters['technician_id'] = $interventionTechnicianId !== false && $interventionTechnicianId > 0 ? (string) $interventionTechnicianId : '';
    if (($interventionFilters['from'] !== '' && !valid_date($interventionFilters['from'])) || ($interventionFilters['to'] !== '' && !valid_date($interventionFilters['to'])) || ($interventionFilters['from'] !== '' && $interventionFilters['to'] !== '' && $interventionFilters['from'] > $interventionFilters['to'])) {
        flash('danger', 'La période sélectionnée est invalide.');
        $interventionFilters['from'] = $interventionFilters['to'] = '';
    }
    if ($user['role'] === 'admin') {
        $interventionWhere = [];
        $interventionParams = [];
        if ($interventionFilters['q'] !== '') {
            $interventionWhere[] = '(t.title LIKE :ticket_title OR i.description LIKE :description OR i.diagnosis LIKE :diagnosis OR i.solution LIKE :solution OR i.result LIKE :result)';
            foreach (['ticket_title','description','diagnosis','solution','result'] as $key) $interventionParams[$key] = '%' . $interventionFilters['q'] . '%';
        }
        if ($interventionFilters['technician_id'] !== '') {
            $interventionWhere[] = 'i.technician_id=:technician_id';
            $interventionParams['technician_id'] = $interventionFilters['technician_id'];
        }
        if ($interventionFilters['from'] !== '') {
            $interventionWhere[] = 'i.occurred_at>=:intervention_from';
            $interventionParams['intervention_from'] = $interventionFilters['from'] . ' 00:00:00';
        }
        if ($interventionFilters['to'] !== '') {
            $interventionWhere[] = 'i.occurred_at<DATE_ADD(:intervention_to,INTERVAL 1 DAY)';
            $interventionParams['intervention_to'] = $interventionFilters['to'] . ' 00:00:00';
        }
        $interventionWhereSql = $interventionWhere ? ' WHERE ' . implode(' AND ', $interventionWhere) : '';
        $pdo = \App\Database::connection();
        $interventionBase = ' FROM ticket_interventions i JOIN tickets t ON t.id=i.ticket_id JOIN users u ON u.id=i.technician_id' . $interventionWhereSql;
        $interventionCount = $pdo->prepare('SELECT COUNT(*)' . $interventionBase);
        $interventionCount->execute($interventionParams);
        $interventionTotal = (int) $interventionCount->fetchColumn();
        $interventionPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
        $interventionPages = max(1, (int) ceil($interventionTotal / 20));
        $interventionPage = min($interventionPage, $interventionPages);
        $interventionStatement = $pdo->prepare('SELECT i.*,t.title ticket_title,t.deleted_at ticket_deleted_at,u.name technician_name' . $interventionBase . ' ORDER BY i.occurred_at DESC,i.id DESC LIMIT 20 OFFSET ' . (($interventionPage - 1) * 20));
        $interventionStatement->execute($interventionParams);
        $interventions = $interventionStatement->fetchAll();
        $interventionTechnicians = $pdo->query("SELECT id,name FROM users WHERE role='technician' ORDER BY name")->fetchAll();
    } else {
        $interventions = Intervention::allForUser($user);
        $interventionTotal = count($interventions);
        $interventionPages = 1;
        $interventionPage = 1;
        $interventionTechnicians = [];
    }
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">HISTORIQUE SUPPORT</p><h1 class="h2 mb-1"><?= e($title) ?></h1><p class="text-muted mb-0">Les comptes rendus sont classés chronologiquement.</p></div></div>
    <?php if ($user['role'] === 'admin'): ?><form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="interventions"><div class="row g-3 align-items-end"><div class="col-md-5"><label class="form-label" for="interventionSearch">Recherche</label><input class="form-control" id="interventionSearch" name="q" value="<?= e($interventionFilters['q']) ?>" placeholder="Ticket, diagnostic ou résultat"></div><div class="col-sm-6 col-md-3"><label class="form-label" for="interventionTechnician">Technicien</label><select class="form-select" id="interventionTechnician" name="technician_id"><option value="">Tous</option><?php foreach ($interventionTechnicians as $technician): ?><option value="<?= (int) $technician['id'] ?>" <?= $interventionFilters['technician_id'] === (string) $technician['id'] ? 'selected' : '' ?>><?= e($technician['name']) ?></option><?php endforeach; ?></select></div><div class="col-sm-6 col-md-2"><label class="form-label" for="interventionFrom">Du</label><input class="form-control" id="interventionFrom" type="date" name="from" value="<?= e($interventionFilters['from']) ?>"></div><div class="col-sm-6 col-md-2"><label class="form-label" for="interventionTo">Au</label><input class="form-control" id="interventionTo" type="date" name="to" value="<?= e($interventionFilters['to']) ?>"></div><div class="col-12"><button class="btn btn-primary">Filtrer les interventions</button></div></div></div></form><?php endif; ?>
    <div class="table-responsive"><table class="table table-hover align-middle">
      <thead><tr><th>Date de l’intervention</th><th>Ticket</th><th>Auteur / création</th><th>Travail effectué</th><th>Diagnostic</th><th>Solution</th><th>Résultat</th></tr></thead>
      <tbody>
      <?php if (!$interventions): ?><tr><td colspan="7">Aucune intervention enregistrée.</td></tr><?php endif; ?>
      <?php foreach ($interventions as $intervention): ?>
        <tr>
          <td><?= e($intervention['occurred_at']) ?></td>
          <td>
            <?php if ($intervention['ticket_deleted_at'] === null): ?>
              <a href="?action=ticket&id=<?= (int) $intervention['ticket_id'] ?>">#<?= (int) $intervention['ticket_id'] ?> · <?= e($intervention['ticket_title']) ?></a>
            <?php else: ?>
              #<?= (int) $intervention['ticket_id'] ?> · <?= e($intervention['ticket_title']) ?> <span class="badge text-bg-secondary">Supprimé</span>
            <?php endif; ?>
          </td>
          <td><?= e($intervention['technician_name']) ?><small class="d-block text-muted">Enregistré le <?= e($intervention['created_at']) ?></small></td>
          <td><?= nl2br(e($intervention['description'])) ?></td>
          <td><?= nl2br(e($intervention['diagnosis'])) ?></td>
          <td><?= nl2br(e($intervention['solution'])) ?></td>
          <td><?= nl2br(e($intervention['result'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($interventionPages > 1): ?><nav class="mt-4" aria-label="Pagination des interventions"><ul class="pagination justify-content-center"><?php for ($page = 1; $page <= $interventionPages; $page++): ?><li class="page-item <?= $interventionPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action'=>'interventions', ...$interventionFilters, 'page'=>$page])) ?>"><?= $page ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'phone-calls') {
    $title = 'Appels téléphoniques';
    $filters = [
        'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
        'direction' => is_string($_GET['direction'] ?? null) ? $_GET['direction'] : '',
        'from' => is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '',
        'to' => is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '',
        'ticket_id' => is_string($_GET['ticket_id'] ?? null) ? trim($_GET['ticket_id']) : '',
        'created_by' => is_string($_GET['created_by'] ?? null) ? trim($_GET['created_by']) : '',
    ];
    $ticketFilterId = filter_var($filters['ticket_id'], FILTER_VALIDATE_INT);
    $filters['ticket_id'] = $ticketFilterId !== false && $ticketFilterId > 0 ? (string) $ticketFilterId : '';
    $creatorFilterId = filter_var($filters['created_by'], FILTER_VALIDATE_INT);
    $filters['created_by'] = $creatorFilterId !== false && $creatorFilterId > 0 ? (string) $creatorFilterId : '';
    if (!in_array($filters['direction'], ['', 'entrant', 'sortant'], true)) {
        $filters['direction'] = '';
    }
    if (($filters['from'] !== '' && !valid_date($filters['from']))
        || ($filters['to'] !== '' && !valid_date($filters['to']))
        || ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to'])) {
        flash('danger', 'La période sélectionnée est invalide.');
        $filters['from'] = '';
        $filters['to'] = '';
    }
    $phoneCallPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $result = PhoneCall::search($user, $filters, $phoneCallPage);
    $callCreators = $user['role'] === 'admin'
        ? \App\Database::connection()->query("SELECT id,name FROM users WHERE role IN ('technician','admin') ORDER BY name")->fetchAll()
        : [];
    ob_start(); ?>
    <h1 class="mb-4">Journal des appels</h1>
    <form method="post" class="card card-body mb-4">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="phone-call-create">
      <h2 class="h4">Enregistrer un appel</h2>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label" for="callerName">Personne appelante</label><input class="form-control" id="callerName" name="caller_name" maxlength="150" required></div>
        <div class="col-md-6"><label class="form-label" for="phoneNumber">Téléphone (facultatif)</label><input class="form-control" id="phoneNumber" name="phone_number" maxlength="40"></div>
        <div class="col-md-4"><label class="form-label" for="callDirection">Type</label><select class="form-select" id="callDirection" name="direction" required><option value="entrant">Entrant</option><option value="sortant">Sortant</option></select></div>
        <div class="col-md-4"><label class="form-label" for="calledAt">Date et heure</label><input class="form-control" id="calledAt" type="datetime-local" name="called_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></div>
        <div class="col-md-4"><label class="form-label" for="callDuration">Durée en minutes (facultatif)</label><input class="form-control" id="callDuration" type="number" min="0" max="4294967295" name="duration_minutes"></div>
        <div class="col-md-6"><label class="form-label" for="callReason">Motif</label><input class="form-control" id="callReason" name="reason" maxlength="255" required></div>
        <div class="col-md-6"><label class="form-label" for="callTicket">Ticket associé (facultatif, numéro)</label><input class="form-control" id="callTicket" type="number" min="1" name="ticket_id"><small class="form-text">Le ticket doit être accessible à votre rôle.</small></div>
        <div class="col-md-6"><label class="form-label" for="callSummary">Résumé de la conversation</label><textarea class="form-control" id="callSummary" name="summary" rows="3" maxlength="10000" required></textarea></div>
        <div class="col-md-6"><label class="form-label" for="callOutcome">Résultat de l’appel</label><textarea class="form-control" id="callOutcome" name="outcome" rows="3" maxlength="10000" required></textarea></div>
        <div class="col-12"><button class="btn btn-primary">Enregistrer l’appel</button></div>
      </div>
    </form>
    <form method="get" class="card card-body mb-4">
      <input type="hidden" name="action" value="phone-calls">
      <h2 class="h4">Rechercher et filtrer</h2>
      <div class="row g-3 align-items-end">
        <div class="col-lg-4"><label class="form-label" for="callQuery">Recherche</label><input class="form-control" id="callQuery" name="q" value="<?= e($filters['q']) ?>" placeholder="Nom, numéro, motif, résumé ou résultat"></div>
        <div class="col-md-4 col-lg-2"><label class="form-label" for="callFilterDirection">Type</label><select class="form-select" id="callFilterDirection" name="direction"><option value="">Tous</option><option value="entrant" <?= $filters['direction'] === 'entrant' ? 'selected' : '' ?>>Entrant</option><option value="sortant" <?= $filters['direction'] === 'sortant' ? 'selected' : '' ?>>Sortant</option></select></div>
        <div class="col-md-4 col-lg-2"><label class="form-label" for="callFilterFrom">Du</label><input class="form-control" id="callFilterFrom" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
        <div class="col-md-4 col-lg-2"><label class="form-label" for="callFilterTo">Au</label><input class="form-control" id="callFilterTo" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
        <div class="col-md-4 col-lg-2"><label class="form-label" for="callFilterTicket">Numéro du ticket</label><input class="form-control" id="callFilterTicket" type="number" min="1" name="ticket_id" value="<?= e($filters['ticket_id']) ?>"></div>
        <?php if ($user['role'] === 'admin'): ?><div class="col-md-4 col-lg-2"><label class="form-label" for="callFilterCreator">Enregistré par</label><select class="form-select" id="callFilterCreator" name="created_by"><option value="">Tous</option><?php foreach ($callCreators as $creator): ?><option value="<?= (int) $creator['id'] ?>" <?= $filters['created_by'] === (string) $creator['id'] ? 'selected' : '' ?>><?= e($creator['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="col-md-4 col-lg-2"><button class="btn btn-outline-primary w-100">Filtrer</button></div>
      </div>
    </form>
    <p class="text-muted"><?= (int) $result['total'] ?> appel(s) trouvé(s).</p>
    <div class="table-responsive"><table class="table table-hover align-middle">
      <thead><tr><th>Date</th><th>Type</th><th>Appelant</th><th>Motif</th><th>Résumé</th><th>Résultat</th><th>Durée</th><th>Ticket</th><th>Enregistré par</th></tr></thead>
      <tbody>
      <?php if (!$result['items']): ?><tr><td colspan="9">Aucun appel trouvé.</td></tr><?php endif; ?>
      <?php foreach ($result['items'] as $call): ?>
        <tr>
          <td><?= e($call['called_at']) ?></td>
          <td><?= $call['direction'] === 'entrant' ? 'Entrant' : 'Sortant' ?></td>
          <td><?= e($call['caller_name']) ?><?php if ($call['phone_number']): ?><br><small><?= e($call['phone_number']) ?></small><?php endif; ?></td>
          <td><?= e($call['reason']) ?></td>
          <td><?= nl2br(e($call['summary'])) ?></td>
          <td><?= nl2br(e($call['outcome'])) ?></td>
          <td><?= $call['duration_minutes'] === null ? '—' : (int) $call['duration_minutes'] . ' min' ?></td>
          <td>
            <?php if ($call['ticket_id'] === null): ?>—
            <?php elseif ($call['ticket_deleted_at'] === null): ?><a href="?action=ticket&id=<?= (int) $call['ticket_id'] ?>">#<?= (int) $call['ticket_id'] ?> · <?= e($call['ticket_title']) ?></a>
            <?php else: ?>#<?= (int) $call['ticket_id'] ?> · <span class="badge text-bg-secondary">Ticket supprimé</span><?php endif; ?>
          </td>
          <td><?= e($call['creator_name'] ?? 'Compte supprimé') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($result['pages'] > 1): ?>
      <nav aria-label="Pagination des appels"><ul class="pagination">
      <?php for ($page = 1; $page <= $result['pages']; $page++): ?>
        <li class="page-item <?= $page === $phoneCallPage ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action' => 'phone-calls', ...$filters, 'page' => $page])) ?>"><?= $page ?></a></li>
      <?php endfor; ?>
      </ul></nav>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'knowledge') {
    $title = 'Base de connaissances';
    $query = $queryString('q');
    $categoryInput = filter_var($queryString('category'), FILTER_VALIDATE_INT);
    $categoryId = $categoryInput !== false && $categoryInput > 0 ? $categoryInput : null;
    $articles = Knowledge::search($query, $categoryId);
    $knowledgeCategories = Category::all();
    ob_start(); ?>
    <div class="mb-4"><p class="employee-eyebrow mb-1">Centre d’aide</p><h1 class="h2 mb-2">Base de connaissances</h1><p class="text-muted mb-0">Consultez les guides et solutions proposés par notre équipe support.</p></div>
    <form method="get" class="card employee-card mb-4"><div class="card-body"><input type="hidden" name="action" value="knowledge"><div class="row g-3 align-items-end"><div class="col-md-7"><label class="form-label" for="knowledgeQuery">Rechercher un article</label><input class="form-control" id="knowledgeQuery" name="q" value="<?= e($query) ?>" placeholder="Mot-clé ou sujet"></div><div class="col-md-3"><label class="form-label" for="knowledgeCategory">Catégorie</label><select class="form-select" id="knowledgeCategory" name="category"><option value="">Toutes les catégories</option><?php foreach ($knowledgeCategories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Rechercher</button></div></div></div></form>
    <?php if($user['role']==='admin'): ?><form method="post" class="card card-body mb-4"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="knowledge-save"><label class="form-label">Titre</label><input class="form-control mb-2" name="title" required><label class="form-label">Contenu</label><textarea class="form-control mb-2" name="content" rows="5" required></textarea><select class="form-select mb-2" name="category_id"><option value="0">Toutes catégories</option><?php foreach(Category::all() as $category): ?><option value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><button class="btn btn-primary">Créer l’article</button></form><?php endif; ?>
    <?php if (!$articles): ?><p class="employee-empty-state">Aucun article trouvé dans cette catégorie.</p><?php endif; ?>
    <div class="row g-3"><?php foreach($articles as $article): ?><div class="col-lg-6"><article class="card employee-card h-100"><div class="card-body"><div class="d-flex justify-content-between gap-2"><h2 class="h5"><?= e($article['title']) ?></h2><?php if($article['category_name']): ?><span class="badge text-bg-light align-self-start"><?= e($article['category_name']) ?></span><?php endif; ?></div><div class="employee-article-content mt-2"><?= nl2br(e($article['content'])) ?></div><?php if($user['role']==='admin'): ?><form method="post" class="mt-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="knowledge-toggle"><input type="hidden" name="id" value="<?= $article['id'] ?>"><input type="hidden" name="active" value="<?= $article['is_active']?0:1 ?>"><button class="btn btn-sm <?= $article['is_active']?'btn-warning':'btn-success' ?>"><?= $article['is_active']?'Désactiver':'Activer' ?></button></form><?php endif; ?></div></article></div><?php endforeach; ?></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'sla' && $user['role'] === 'admin') {
    $title = 'Paramètres SLA';
    $pdo = \App\Database::connection();
    $rules = $pdo->query('SELECT * FROM sla_settings ORDER BY priority')->fetchAll();
    ob_start(); ?><h1 class="mb-4">Règles SLA</h1><?php foreach($rules as $rule): ?><form method="post" class="card card-body mb-2"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="sla-save"><input type="hidden" name="priority" value="<?= e($rule['priority']) ?>"><strong><?= e($rule['priority']) ?></strong><div class="row g-2 mt-1"><div class="col-md-4"><input class="form-control" type="number" min="1" name="first_response_minutes" value="<?= $rule['first_response_minutes'] ?>"></div><div class="col-md-4"><input class="form-control" type="number" min="1" name="resolution_minutes" value="<?= $rule['resolution_minutes'] ?>"></div><div class="col-md-4"><button class="btn btn-primary w-100">Enregistrer</button></div></div></form><?php endforeach; ?><?php $content = ob_get_clean();
} elseif ($action === 'profile') {
    $title = 'Mon profil'; $account = User::find((int) $user['id']);
    ob_start(); ?>
    <?php if ($user['role'] === 'admin'): ?>
      <div class="mb-4"><p class="admin-eyebrow mb-1">Mon compte</p><h1 class="h2">Profil administrateur</h1></div>
      <form method="post" class="card admin-card"><div class="card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="profile"><label class="form-label" for="adminProfileName">Nom</label><input class="form-control mb-3" id="adminProfileName" name="name" value="<?= e($account['name']) ?>" required><label class="form-label" for="adminProfileEmail">Adresse e-mail</label><input class="form-control mb-3" id="adminProfileEmail" name="email" type="email" value="<?= e($account['email']) ?>" required><label class="form-label" for="adminProfilePassword">Nouveau mot de passe (facultatif)</label><input class="form-control mb-3" id="adminProfilePassword" name="password" type="password" minlength="8"><button class="btn btn-primary">Enregistrer</button></div></form>
    <?php else: ?>
      <div class="mb-4"><p class="<?= $user['role'] === 'technician' ? 'technician-eyebrow' : 'employee-eyebrow' ?> mb-1">Mon compte</p><h1 class="h2">Mon profil</h1></div>
      <section class="card <?= $user['role'] === 'technician' ? 'technician-card' : 'employee-card' ?> mb-4"><div class="card-body"><h2 class="h5 mb-3">Informations du compte</h2><dl class="row mb-0"><dt class="col-sm-3">Nom</dt><dd class="col-sm-9"><?= e($account['name']) ?></dd><dt class="col-sm-3">Adresse e-mail</dt><dd class="col-sm-9"><?= e($account['email']) ?></dd><dt class="col-sm-3">Rôle</dt><dd class="col-sm-9"><span class="badge text-bg-primary"><?= $user['role'] === 'technician' ? 'Technicien' : 'Employé' ?></span></dd><dt class="col-sm-3">Compte créé le</dt><dd class="col-sm-9"><?= e(date('d/m/Y', strtotime($account['created_at']))) ?></dd></dl></div></section>
      <form method="post" action="?action=profile-password" class="card <?= $user['role'] === 'technician' ? 'technician-card' : 'employee-card' ?>"><div class="card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="profile-password"><h2 class="h5 mb-3">Changer mon mot de passe</h2><label class="form-label" for="currentPassword">Mot de passe actuel</label><input class="form-control mb-3" id="currentPassword" type="password" name="current_password" autocomplete="current-password" required><label class="form-label" for="newPassword">Nouveau mot de passe</label><input class="form-control mb-3" id="newPassword" type="password" name="new_password" minlength="8" autocomplete="new-password" required><label class="form-label" for="confirmPassword">Confirmer le nouveau mot de passe</label><input class="form-control mb-3" id="confirmPassword" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required><p class="form-text">Votre nom, votre adresse e-mail et votre rôle ne peuvent pas être modifiés depuis cet espace.</p><button class="btn btn-primary">Mettre à jour le mot de passe</button></div></form>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif (in_array($action, ['approvals', 'approval-requests'], true)) {
    $isAdminApprovalList = $action === 'approval-requests';
    $title = $isAdminApprovalList ? 'Demandes à approuver' : 'Mes demandes d’approbation';
    $filters = [
        'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
        'status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : '',
        'from' => is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '',
        'to' => is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '',
    ];
    if (!in_array($filters['status'], ['', 'pending', 'approved', 'rejected', 'cancelled'], true)) {
        $filters['status'] = '';
    }
    if (
        ($filters['from'] !== '' && !valid_date($filters['from']))
        || ($filters['to'] !== '' && !valid_date($filters['to']))
        || ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to'])
    ) {
        $filters['from'] = '';
        $filters['to'] = '';
    }
    $page = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $result = ApprovalRequest::search(
        $isAdminApprovalList ? null : (int) $user['id'],
        $filters,
        $page
    );
    $categories = Category::all();
    $statusLabels = ['pending' => 'En attente', 'approved' => 'Approuvée', 'rejected' => 'Refusée', 'cancelled' => 'Annulée'];
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><p class="employee-eyebrow mb-1"><?= $isAdminApprovalList ? 'VALIDATION' : 'SUIVI DE DEMANDE' ?></p><h1 class="h2 mb-1"><?= e($title) ?></h1><p class="text-muted mb-0"><?= (int) $result['total'] ?> demande(s).</p></div>
      <?php if (!$isAdminApprovalList): ?><a href="?action=new-ticket" class="btn btn-outline-primary">Créer un ticket directement</a><?php endif; ?>
    </div>
    <?php if (!$isAdminApprovalList): ?>
    <form method="post" class="card employee-card mb-4">
      <div class="card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="approval-create">
        <h2 class="h5">Soumettre une nouvelle demande</h2><p class="text-muted">Un administrateur doit approuver la demande avant qu’un ticket soit créé.</p>
        <div class="row g-3">
          <div class="col-md-8"><label class="form-label" for="approvalTitle">Titre</label><input class="form-control" id="approvalTitle" name="title" maxlength="180" required></div>
          <div class="col-md-4"><label class="form-label" for="approvalCategory">Catégorie</label><select class="form-select" id="approvalCategory" name="category_id" required><option value="">Choisir</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label" for="approvalPriority">Priorité</label><select class="form-select" id="approvalPriority" name="priority"><option value="faible">Faible</option><option value="normale" selected>Normale</option><option value="élevée">Élevée</option><option value="urgente">Urgente</option></select></div>
          <div class="col-md-8"><label class="form-label" for="approvalDescription">Description</label><textarea class="form-control" id="approvalDescription" name="description" rows="3" maxlength="10000" required></textarea></div>
          <div class="col-12"><label class="form-label" for="approvalDetails">Autres précisions <span class="text-muted">(facultatif)</span></label><textarea class="form-control" id="approvalDetails" name="additional_details" rows="3" maxlength="5000"></textarea></div>
          <div class="col-12"><button class="btn btn-primary">Envoyer pour approbation</button></div>
        </div>
      </div>
    </form>
    <?php endif; ?>
    <form method="get" class="card card-body mb-4">
      <input type="hidden" name="action" value="<?= $isAdminApprovalList ? 'approval-requests' : 'approvals' ?>">
      <div class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label" for="approvalSearch">Recherche</label><input class="form-control" id="approvalSearch" name="q" value="<?= e($filters['q']) ?>" placeholder="Titre, numéro<?= $isAdminApprovalList ? ' ou demandeur' : '' ?>"></div>
        <div class="col-sm-6 col-md-2"><label class="form-label" for="approvalStatus">État</label><select class="form-select" id="approvalStatus" name="status"><option value="">Tous</option><?php foreach ($statusLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-6 col-md-2"><label class="form-label" for="approvalFrom">Du</label><input class="form-control" id="approvalFrom" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
        <div class="col-sm-6 col-md-2"><label class="form-label" for="approvalTo">Au</label><input class="form-control" id="approvalTo" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
        <div class="col-sm-6 col-md-2"><button class="btn btn-outline-primary w-100">Filtrer</button></div>
      </div>
    </form>
    <div class="table-responsive card employee-card"><table class="table table-hover align-middle mb-0"><thead><tr><th>Demande</th><?php if ($isAdminApprovalList): ?><th>Demandeur</th><?php endif; ?><th>Catégorie</th><th>Priorité</th><th>État</th><th>Créée le</th><th></th></tr></thead><tbody>
      <?php if (!$result['items']): ?><tr><td colspan="<?= $isAdminApprovalList ? 7 : 6 ?>" class="text-muted p-3">Aucune demande trouvée.</td></tr><?php endif; ?>
      <?php foreach ($result['items'] as $request): ?><tr>
        <td><a href="?action=approval-request&id=<?= (int) $request['id'] ?>"><strong>#<?= (int) $request['id'] ?> · <?= e($request['title']) ?></strong></a></td>
        <?php if ($isAdminApprovalList): ?><td><?= e($request['requester_name']) ?></td><?php endif; ?>
        <td><?= e($request['category_name']) ?></td><td><?= e(ucfirst($request['priority'])) ?></td><td><?= e($statusLabels[$request['status']] ?? $request['status']) ?></td><td><?= e(date('d/m/Y H:i', strtotime($request['created_at']))) ?></td>
        <td><a class="btn btn-sm btn-outline-primary" href="?action=approval-request&id=<?= (int) $request['id'] ?>">Détail</a></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if ($result['pages'] > 1): ?><nav class="mt-4" aria-label="Pagination demandes"><ul class="pagination"><?php for ($pageNumber = 1; $pageNumber <= $result['pages']; $pageNumber++): ?><li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action' => $action, 'q' => $filters['q'], 'status' => $filters['status'], 'from' => $filters['from'], 'to' => $filters['to'], 'page' => $pageNumber])) ?>"><?= $pageNumber ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'approval-request') {
    $requestId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    $request = $requestId !== false && $requestId > 0
        ? ApprovalRequest::find((int) $requestId, $user['role'] === 'admin' ? null : (int) $user['id'])
        : null;
    if (!$request) {
        http_response_code(404);
        exit('Demande introuvable.');
    }
    $title = 'Demande #' . (int) $request['id'];
    $history = $user['role'] === 'admin'
        ? ApprovalRequest::history((int) $request['id'])
        : ApprovalRequest::requesterHistory((int) $request['id'], (int) $user['id']);
    $statusLabels = ['pending' => 'En attente', 'approved' => 'Approuvée', 'rejected' => 'Refusée', 'cancelled' => 'Annulée'];
    ob_start(); ?>
    <p class="employee-eyebrow mb-1"><a href="?action=<?= $user['role'] === 'admin' ? 'approval-requests' : 'approvals' ?>">← Retour aux demandes</a></p>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><h1 class="h2 mb-1"><?= e($request['title']) ?></h1><p class="text-muted mb-0">Demande #<?= (int) $request['id'] ?> · <?= e($request['requester_name']) ?> · <?= e(date('d/m/Y H:i', strtotime($request['created_at']))) ?></p></div><span class="badge text-bg-secondary"><?= e($statusLabels[$request['status']] ?? $request['status']) ?></span></div>
    <section class="card card-body mb-4"><dl class="row mb-0"><dt class="col-sm-3">Catégorie</dt><dd class="col-sm-9"><?= e($request['category_name']) ?></dd><dt class="col-sm-3">Priorité</dt><dd class="col-sm-9"><?= e(ucfirst($request['priority'])) ?></dd><dt class="col-sm-3">Description</dt><dd class="col-sm-9"><?= nl2br(e($request['description'])) ?></dd><?php if ($request['ticket_id']): ?><dt class="col-sm-3">Ticket créé</dt><dd class="col-sm-9"><a href="?action=ticket&id=<?= (int) $request['ticket_id'] ?>">#<?= (int) $request['ticket_id'] ?> · <?= e($request['ticket_title'] ?? 'Ouvrir le ticket') ?></a></dd><?php endif; ?></dl></section>
    <?php if ($user['role'] === 'admin' && $request['status'] === 'pending'): ?>
      <section class="card card-body mb-4"><h2 class="h5">Décision</h2><div class="d-flex flex-wrap gap-2 mb-3"><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="approval-approve"><input type="hidden" name="id" value="<?= (int) $request['id'] ?>"><button class="btn btn-success">Approuver la demande</button></form></div>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="approval-reject"><input type="hidden" name="id" value="<?= (int) $request['id'] ?>"><label class="form-label" for="rejectionComment">Commentaire requis pour le rejet</label><textarea class="form-control mb-2" id="rejectionComment" name="comment" rows="3" maxlength="5000" required></textarea><button class="btn btn-outline-danger">Rejeter la demande</button></form>
      </section>
    <?php elseif ($user['role'] === 'admin' && $request['status'] === 'approved' && $request['ticket_id'] === null): ?>
      <section class="card card-body mb-4"><h2 class="h5">Demande approuvée</h2><p>La demande est approuvée. Vous pouvez créer un ticket correspondant pour la transmettre au support.</p><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="approval-create-ticket"><input type="hidden" name="id" value="<?= (int) $request['id'] ?>"><button class="btn btn-primary">Créer le ticket associé</button></form></section>
    <?php endif; ?>
    <?php if ($user['role'] === 'admin' || $request['status'] !== 'rejected'): ?>
    <section class="card card-body"><h2 class="h5">Historique des décisions</h2><?php if (!$history): ?><p class="text-muted mb-0">Aucun événement enregistré.</p><?php else: ?><ol class="mb-0"><?php foreach ($history as $event): ?><li class="mb-3"><strong><?= e(match ($event['event_type']) {'submitted' => 'Demande soumise', 'approved' => 'Demande approuvée', 'rejected' => 'Demande rejetée', 'cancelled' => 'Demande annulée', 'ticket_created' => 'Ticket associé créé', default => $event['event_type']}) ?></strong><span class="d-block small text-muted"><?= $user['role'] === 'admin' ? e($event['actor_name'] ?? 'Compte supprimé') . ' · ' : '' ?><?= e(date('d/m/Y H:i', strtotime($event['created_at']))) ?></span><?php if ($user['role'] === 'admin' && !empty($event['comment'])): ?><p class="mb-0 mt-1"><?= nl2br(e($event['comment'])) ?></p><?php endif; ?></li><?php endforeach; ?></ol><?php endif; ?></section>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'security' && $user['role'] === 'admin') {
    $title = 'Sécurité et activité sensible';
    $filters = [
        'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
        'type' => is_string($_GET['type'] ?? null) ? $_GET['type'] : '',
        'severity' => is_string($_GET['severity'] ?? null) ? $_GET['severity'] : '',
        'from' => is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '',
        'to' => is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '',
    ];
    $activityTypes = array_column(
        \App\Database::connection()->query('SELECT DISTINCT action FROM activity_log ORDER BY action LIMIT 100')->fetchAll(),
        'action'
    );
    if (
        !in_array($filters['type'], ['', 'login_success', 'login_failed', 'logout'], true)
        && !in_array($filters['type'], $activityTypes, true)
    ) {
        $filters['type'] = '';
    }
    if (!in_array($filters['severity'], ['', 'info', 'warning', 'critical'], true)) {
        $filters['severity'] = '';
    }
    if (
        ($filters['from'] !== '' && !valid_date($filters['from']))
        || ($filters['to'] !== '' && !valid_date($filters['to']))
        || ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to'])
    ) {
        $filters['from'] = '';
        $filters['to'] = '';
    }
    $securityPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $feed = SecurityEvent::adminFeed($filters, $securityPage);
    $repeatedFailures = SecurityEvent::repeatedFailures();
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">SURVEILLANCE</p><h1 class="h2 mb-1">Sécurité et activité sensible</h1><p class="text-muted mb-0">Les actions métier sensibles restent consignées dans le journal d’activité existant.</p></div></div>
    <section class="card admin-card mb-4"><div class="card-body"><h2 class="h5">Signaux à examiner</h2><p class="small text-muted">Détection explicable : au moins 5 échecs de connexion depuis la même adresse IP valide sur les 15 dernières minutes. Aucun compte n’est automatiquement bloqué.</p><?php if (!$repeatedFailures): ?><p class="mb-0">Aucun signal ne dépasse ce seuil.</p><?php else: ?><ul class="mb-0"><?php foreach ($repeatedFailures as $failure): ?><li><?= (int) $failure['failure_count'] ?> échecs depuis <code><?= e($failure['ip_address']) ?></code> · dernier événement <?= e(date('d/m/Y H:i:s', strtotime($failure['last_seen']))) ?></li><?php endforeach; ?></ul><?php endif; ?></div></section>
    <form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="security"><div class="row g-3 align-items-end">
      <div class="col-lg-3"><label class="form-label" for="securityQuery">Recherche</label><input class="form-control" id="securityQuery" name="q" value="<?= e($filters['q']) ?>" placeholder="Utilisateur, IP ou détail"></div>
      <div class="col-sm-6 col-lg-2"><label class="form-label" for="securityType">Type</label><select class="form-select" id="securityType" name="type"><option value="">Tous les types</option><option value="login_success" <?= $filters['type'] === 'login_success' ? 'selected' : '' ?>>Connexion réussie</option><option value="login_failed" <?= $filters['type'] === 'login_failed' ? 'selected' : '' ?>>Échec de connexion</option><option value="logout" <?= $filters['type'] === 'logout' ? 'selected' : '' ?>>Déconnexion</option><?php foreach ($activityTypes as $activityType): ?><option value="<?= e($activityType) ?>" <?= $filters['type'] === $activityType ? 'selected' : '' ?>>Journal · <?= e($activityType) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-6 col-lg-2"><label class="form-label" for="securitySeverity">Sévérité</label><select class="form-select" id="securitySeverity" name="severity"><option value="">Toutes</option><option value="info" <?= $filters['severity'] === 'info' ? 'selected' : '' ?>>Info</option><option value="warning" <?= $filters['severity'] === 'warning' ? 'selected' : '' ?>>Avertissement</option><option value="critical" <?= $filters['severity'] === 'critical' ? 'selected' : '' ?>>Critique</option></select></div>
      <div class="col-sm-6 col-lg-2"><label class="form-label" for="securityFrom">Du</label><input class="form-control" id="securityFrom" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="col-sm-6 col-lg-2"><label class="form-label" for="securityTo">Au</label><input class="form-control" id="securityTo" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
      <div class="col-lg-1"><button class="btn btn-primary w-100">Filtrer</button></div>
    </div></div></form>
    <p class="text-muted"><?= (int) $feed['total'] ?> événement(s) trouvé(s).</p>
    <div class="table-responsive card admin-card"><table class="table admin-table table-hover align-middle mb-0"><thead><tr><th>Date</th><th>Source</th><th>Événement</th><th>Sévérité</th><th>Utilisateur</th><th>IP</th><th>Détail</th></tr></thead><tbody>
      <?php if (!$feed['items']): ?><tr><td colspan="7" class="admin-empty">Aucun événement ne correspond aux filtres.</td></tr><?php endif; ?>
      <?php foreach ($feed['items'] as $event): ?><tr><td><?= e(date('d/m/Y H:i:s', strtotime($event['created_at']))) ?></td><td><?= $event['source'] === 'security' ? 'Sécurité' : 'Journal d’activité' ?></td><td><?= e($event['event_type']) ?></td><td><?= e($event['severity'] ?? '—') ?></td><td><?= e($event['actor_name'] ?? 'Compte inconnu') ?></td><td><?= e($event['ip_address'] ?? '—') ?></td><td><?= e($event['details'] ?? '—') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if ($feed['pages'] > 1): ?><nav class="mt-4" aria-label="Pagination sécurité"><ul class="pagination"><?php for ($pageNumber = 1; $pageNumber <= $feed['pages']; $pageNumber++): ?><li class="page-item <?= $pageNumber === $securityPage ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action' => 'security', 'q' => $filters['q'], 'type' => $filters['type'], 'severity' => $filters['severity'], 'from' => $filters['from'], 'to' => $filters['to'], 'page' => $pageNumber])) ?>"><?= $pageNumber ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'messaging' && $user['role'] === 'technician') {
    $title = 'Messagerie entre techniciens';
    $technicianId = (int) $user['id'];
    $messagingInstalled = TechnicianMessage::isInstalled();
    $eligiblePeers = $messagingInstalled ? TechnicianMessage::technicians($technicianId) : [];
    $requestedPeer = filter_var($_GET['with'] ?? null, FILTER_VALIDATE_INT);
    $peerId = $requestedPeer !== false && $requestedPeer > 0 ? $requestedPeer : null;
    $peer = null;
    if ($peerId !== null) {
        foreach ($eligiblePeers as $candidate) {
            if ((int) $candidate['id'] === $peerId) {
                $peer = $candidate;
                break;
            }
        }
        if (!$peer) {
            http_response_code(404);
            exit('Conversation introuvable.');
        }
    }
    $conversations = $messagingInstalled ? TechnicianMessage::conversations($technicianId) : [];
    $messages = $messagingInstalled && $peer
        ? TechnicianMessage::messagesWith($technicianId, $peerId)
        : [];
    if ($messagingInstalled) {
        Notification::markPrivateMessagesRead($technicianId);
    }
    ob_start(); ?>
    <div class="mb-4"><p class="technician-eyebrow mb-1">ÉQUIPE TECHNIQUE</p><h1 class="h2 mb-1">Messagerie</h1><p class="text-muted mb-0">Échangez en privé avec un autre technicien.</p></div>
    <?php if (!$messagingInstalled): ?>
      <div class="alert alert-warning">La messagerie n’est pas encore installée. L’administrateur doit appliquer <code>database/migration_technician_messaging.sql</code>.</div>
    <?php else: ?>
      <div class="row g-3">
        <div class="col-lg-4">
          <section class="card technician-card h-100"><div class="card-body">
            <h2 class="h5">Conversations</h2>
            <form method="get" class="mb-3"><input type="hidden" name="action" value="messaging"><label class="form-label" for="newConversationPeer">Nouveau message</label><div class="input-group"><select class="form-select" id="newConversationPeer" name="with" required><option value="">Choisir un technicien</option><?php foreach ($eligiblePeers as $candidate): ?><option value="<?= (int) $candidate['id'] ?>" <?= $peerId === (int) $candidate['id'] ? 'selected' : '' ?>><?= e($candidate['name']) ?></option><?php endforeach; ?></select><button class="btn btn-outline-primary">Ouvrir</button></div></form>
            <?php if (!$conversations): ?><p class="text-muted mb-0">Aucune conversation existante.</p><?php else: ?><div class="list-group list-group-flush"><?php foreach ($conversations as $conversation): ?><a class="list-group-item list-group-item-action px-0 <?= $peerId === (int) $conversation['peer_id'] ? 'active' : '' ?>" href="?action=messaging&with=<?= (int) $conversation['peer_id'] ?>"><strong><?= e($conversation['peer_name']) ?></strong><span class="d-block small text-truncate"><?= e($conversation['last_message']) ?></span><small><?= e(date('d/m/Y H:i', strtotime($conversation['last_message_at']))) ?></small><?php if ((int) $conversation['unread_count'] > 0): ?><span class="badge text-bg-primary ms-2"><?= (int) $conversation['unread_count'] ?> non lu(s)</span><?php endif; ?></a><?php endforeach; ?></div><?php endif; ?>
          </div></section>
        </div>
        <div class="col-lg-8">
          <section class="card technician-card"><div class="card-body">
            <?php if (!$peer): ?><p class="text-muted mb-0">Sélectionnez un technicien pour afficher ou démarrer une conversation.</p>
            <?php else: ?><h2 class="h5 mb-3">Conversation avec <?= e($peer['name']) ?></h2>
              <div class="list-group list-group-flush mb-3"><?php if (!$messages): ?><p class="text-muted">Aucun message. Commencez la conversation.</p><?php endif; ?><?php foreach ($messages as $message): ?><article class="list-group-item px-0 <?= (int) $message['sender_id'] === $technicianId ? 'text-end' : '' ?>"><div class="d-inline-block text-start rounded border p-3"><p class="mb-1"><?= nl2br(e($message['body'])) ?></p><small class="text-muted"><?= e(date('d/m/Y H:i', strtotime($message['created_at']))) ?><?php if ((int) $message['sender_id'] === $technicianId): ?> · <?= $message['read_at'] ? 'Lu' : 'Envoyé' ?><?php endif; ?></small></div></article><?php endforeach; ?></div>
              <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="message-send"><input type="hidden" name="recipient_id" value="<?= (int) $peer['id'] ?>"><label class="form-label" for="privateMessage">Votre message</label><textarea class="form-control mb-2" id="privateMessage" name="body" rows="4" maxlength="5000" required></textarea><button class="btn btn-primary">Envoyer</button></form>
            <?php endif; ?>
          </div></section>
        </div>
      </div>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'notifications') {
    $title = 'Notifications';
    $isEmployeeNotifications = $user['role'] === 'employe';
    $perPage = 20;
    $requestedPage = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
    $notificationPage = $requestedPage !== false && $requestedPage > 0 ? $requestedPage : 1;
    $notificationTotal = $isEmployeeNotifications
        ? Notification::employeeCount((int) $user['id'])
        : Notification::countForUser((int) $user['id']);
    $notificationPages = max(1, (int) ceil($notificationTotal / $perPage));
    $notificationPage = min($notificationPage, $notificationPages);
    $notifications = $isEmployeeNotifications
        ? Notification::forEmployee((int) $user['id'], $notificationPage, $perPage)
        : Notification::forUser((int) $user['id'], $notificationPage, $perPage);
    $unreadNotificationCount = $isEmployeeNotifications
        ? Notification::employeeUnreadCount((int) $user['id'])
        : Notification::unreadCount((int) $user['id']);
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><p class="employee-eyebrow mb-1">Mon espace</p><h1 class="h2 mb-1">Notifications</h1><p class="text-muted mb-0"><?= $unreadNotificationCount ?> notification(s) non lue(s)</p></div><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="notifications-read-all"><button class="btn btn-outline-primary">Tout marquer comme lu</button></form></div>
    <?php if (!$notifications): ?><p class="employee-empty-state">Vous n’avez aucune notification pour le moment.</p><?php else: ?>
      <div class="list-group employee-notification-list">
        <?php foreach($notifications as $notification): ?>
          <article class="list-group-item <?= $notification['is_read'] ? '' : 'employee-notification-unread' ?>">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
              <div class="flex-grow-1"><?php if($notification['ticket_id']): ?><a class="employee-notification-link" href="?action=ticket&id=<?= (int) $notification['ticket_id'] ?>"><?= e($notification['message']) ?></a><?php elseif (!empty($notification['approval_request_id'])): ?><a class="employee-notification-link" href="?action=approval-request&id=<?= (int) $notification['approval_request_id'] ?>"><?= e($notification['message']) ?></a><?php elseif ($user['role'] === 'technician' && $notification['type'] === 'private_message'): ?><a class="employee-notification-link" href="?action=messaging"><?= e($notification['message']) ?></a><?php else: ?><strong><?= e($notification['message']) ?></strong><?php endif; ?><small class="d-block text-muted mt-1"><?= e(date('d/m/Y H:i', strtotime($notification['created_at']))) ?></small></div>
              <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="notification-read"><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><button class="btn btn-sm <?= $notification['is_read']?'btn-light':'btn-primary' ?>"><?= $notification['is_read']?'Lu':'Marquer comme lu' ?></button></form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <?php if ($notificationPages > 1): ?>
        <nav class="mt-3" aria-label="Pagination des notifications"><ul class="pagination justify-content-center">
          <?php for ($pageNumber = 1; $pageNumber <= $notificationPages; $pageNumber++): ?>
            <li class="page-item <?= $notificationPage === $pageNumber ? 'active' : '' ?>"><a class="page-link" href="?action=notifications&page=<?= $pageNumber ?>"><?= $pageNumber ?></a></li>
          <?php endfor; ?>
        </ul></nav>
      <?php endif; ?>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'team' && $user['role'] === 'admin') {
    $title = 'Équipe technique';
    $teamQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $teamActive = is_string($_GET['active'] ?? null) ? $_GET['active'] : '';
    if (!in_array($teamActive, ['', '0', '1'], true)) $teamActive = '';
    $teamSort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'load';
    if (!in_array($teamSort, ['load', 'name', 'resolved'], true)) $teamSort = 'load';
    $teamPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $teamWhere = ["u.role='technician'"];
    $teamParams = [];
    if ($teamQuery !== '') {
        $teamWhere[] = '(u.name LIKE :team_name OR u.email LIKE :team_email)';
        $teamParams['team_name'] = '%' . $teamQuery . '%';
        $teamParams['team_email'] = '%' . $teamQuery . '%';
    }
    if ($teamActive !== '') {
        $teamWhere[] = 'u.is_active=:team_active';
        $teamParams['team_active'] = $teamActive;
    }
    $teamWhereSql = implode(' AND ', $teamWhere);
    $pdo = \App\Database::connection();
    $teamCountStatement = $pdo->prepare('SELECT COUNT(*) FROM users u WHERE ' . $teamWhereSql);
    $teamCountStatement->execute($teamParams);
    $teamTotal = (int) $teamCountStatement->fetchColumn();
    $teamPages = max(1, (int) ceil($teamTotal / 20));
    $teamPage = min($teamPage, $teamPages);
    $teamOrder = match ($teamSort) {
        'name' => 'u.name ASC',
        'resolved' => 'resolved_count DESC,u.name ASC',
        default => 'active_count DESC,u.name ASC',
    };
    $teamStatement = $pdo->prepare(
        "SELECT u.id,u.name,u.email,u.is_active,
                COUNT(DISTINCT t.id) assigned_count,
                COUNT(DISTINCT CASE WHEN t.status IN ('ouvert','en_cours','en_attente') THEN t.id END) active_count,
                COUNT(DISTINCT CASE WHEN t.status='ouvert' THEN t.id END) open_count,
                COUNT(DISTINCT CASE WHEN t.status='en_cours' THEN t.id END) in_progress_count,
                COUNT(DISTINCT CASE WHEN t.status='resolu' THEN t.id END) resolved_count,
                (SELECT COUNT(*) FROM ticket_interventions i JOIN tickets it ON it.id=i.ticket_id
                 WHERE i.technician_id=u.id AND it.deleted_at IS NULL) intervention_count,
                (SELECT AVG(TIMESTAMPDIFF(SECOND,rt.created_at,rh.resolved_at))
                 FROM tickets rt
                 JOIN (SELECT ticket_id,MIN(created_at) resolved_at FROM ticket_history WHERE new_status='resolu' GROUP BY ticket_id) rh ON rh.ticket_id=rt.id
                 WHERE rt.technician_id=u.id AND rt.deleted_at IS NULL) average_resolution_seconds
         FROM users u LEFT JOIN tickets t ON t.technician_id=u.id AND t.deleted_at IS NULL
         WHERE $teamWhereSql
         GROUP BY u.id,u.name,u.email,u.is_active
         ORDER BY $teamOrder LIMIT 20 OFFSET " . (($teamPage - 1) * 20)
    );
    $teamStatement->execute($teamParams);
    $teamRows = $teamStatement->fetchAll();
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">RESSOURCES SUPPORT</p><h1 class="h2 mb-1">Équipe technique</h1><p class="text-muted mb-0"><?= $teamTotal ?> technicien(s) · charge basée sur les tickets actifs assignés.</p></div><a class="btn btn-outline-primary" href="?action=performance">Vue performance</a></div>
    <form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="team"><div class="row g-3 align-items-end"><div class="col-md-5"><label class="form-label" for="teamSearch">Recherche</label><input class="form-control" id="teamSearch" name="q" value="<?= e($teamQuery) ?>" placeholder="Nom ou e-mail"></div><div class="col-sm-6 col-md-3"><label class="form-label" for="teamActive">État du compte</label><select class="form-select" id="teamActive" name="active"><option value="">Tous</option><option value="1" <?= $teamActive === '1' ? 'selected' : '' ?>>Actif</option><option value="0" <?= $teamActive === '0' ? 'selected' : '' ?>>Désactivé</option></select></div><div class="col-sm-6 col-md-2"><label class="form-label" for="teamSort">Trier par</label><select class="form-select" id="teamSort" name="sort"><option value="load" <?= $teamSort === 'load' ? 'selected' : '' ?>>Charge</option><option value="resolved" <?= $teamSort === 'resolved' ? 'selected' : '' ?>>Résolutions</option><option value="name" <?= $teamSort === 'name' ? 'selected' : '' ?>>Nom</option></select></div><div class="col-md-2"><button class="btn btn-primary w-100">Filtrer</button></div></div></div></form>
    <section class="card admin-card"><div class="table-responsive"><table class="table admin-table align-middle mb-0"><thead><tr><th>Technicien</th><th>Compte</th><th>Tickets assignés</th><th>En cours</th><th>Résolus</th><th>Interventions</th><th>Résolution moyenne</th><th>Charge active</th><th></th></tr></thead><tbody>
      <?php if (!$teamRows): ?><tr><td colspan="9" class="admin-empty">Aucun technicien correspondant.</td></tr><?php endif; ?>
      <?php foreach ($teamRows as $row): $averageSeconds = (int) ($row['average_resolution_seconds'] ?? 0); ?><tr><td><strong><?= e($row['name']) ?></strong><small class="d-block text-muted"><?= e($row['email']) ?></small></td><td><span class="admin-status <?= $row['is_active'] ? 'admin-status-active' : 'admin-status-inactive' ?>"><?= $row['is_active'] ? 'Actif' : 'Désactivé' ?></span></td><td><?= (int) $row['assigned_count'] ?></td><td><?= (int) $row['in_progress_count'] ?></td><td><?= (int) $row['resolved_count'] ?></td><td><?= (int) $row['intervention_count'] ?></td><td><?= $averageSeconds ? e(intdiv($averageSeconds, 3600) . ' h ' . str_pad((string) intdiv($averageSeconds % 3600, 60), 2, '0', STR_PAD_LEFT)) : '—' ?></td><td><span class="admin-workload"><?= (int) $row['active_count'] ?> actifs</span></td><td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?action=users&edit=<?= (int) $row['id'] ?>">Profil</a> <a class="btn btn-sm btn-outline-secondary" href="?action=activity&user_id=<?= (int) $row['id'] ?>">Activité</a> <a class="btn btn-sm btn-outline-secondary" href="?action=interventions&technician_id=<?= (int) $row['id'] ?>">Interventions</a></td></tr><?php endforeach; ?>
    </tbody></table></div></section>
    <?php if ($teamPages > 1): ?><nav class="mt-4" aria-label="Pagination de l’équipe"><ul class="pagination justify-content-center"><?php for ($page = 1; $page <= $teamPages; $page++): ?><li class="page-item <?= $teamPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action'=>'team','q'=>$teamQuery,'active'=>$teamActive,'sort'=>$teamSort,'page'=>$page])) ?>"><?= $page ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'reports' && $user['role'] === 'admin') {
    $title = 'Rapports et statistiques';
    $reportFrom = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : date('Y-m-01');
    $reportTo = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : date('Y-m-d');
    if (!valid_date($reportFrom) || !valid_date($reportTo) || $reportFrom > $reportTo) {
        flash('danger', 'La période sélectionnée est invalide.');
        $reportFrom = date('Y-m-01');
        $reportTo = date('Y-m-d');
    }
    $reportStats = Ticket::stats($user, $reportFrom, $reportTo);
    $reportDaily = Ticket::dailyStats($user, $reportFrom, $reportTo);
    $reportTech = Ticket::technicianStats($reportFrom, $reportTo);
    $pdo = \App\Database::connection();
    $reportPriorityStatement = $pdo->prepare("SELECT priority,COUNT(*) total FROM tickets WHERE deleted_at IS NULL AND created_at>=:from_date AND created_at<DATE_ADD(:to_date,INTERVAL 1 DAY) GROUP BY priority ORDER BY FIELD(priority,'urgente','élevée','normale','faible')");
    $reportPriorityStatement->execute(['from_date' => $reportFrom . ' 00:00:00', 'to_date' => $reportTo . ' 00:00:00']);
    $reportPriority = $reportPriorityStatement->fetchAll();
    $reportCategories = $pdo->prepare("SELECT c.name,COUNT(t.id) total FROM categories c LEFT JOIN tickets t ON t.category_id=c.id AND t.deleted_at IS NULL AND t.created_at>=:from_date AND t.created_at<DATE_ADD(:to_date,INTERVAL 1 DAY) GROUP BY c.id,c.name ORDER BY total DESC");
    $reportCategories->execute(['from_date' => $reportFrom . ' 00:00:00', 'to_date' => $reportTo . ' 00:00:00']);
    $reportCategoryRows = $reportCategories->fetchAll();
    $interventionSummary = $pdo->prepare('SELECT COUNT(*) total FROM ticket_interventions i JOIN tickets t ON t.id=i.ticket_id WHERE t.deleted_at IS NULL AND i.occurred_at>=:from_date AND i.occurred_at<DATE_ADD(:to_date,INTERVAL 1 DAY)');
    $interventionSummary->execute(['from_date' => $reportFrom . ' 00:00:00', 'to_date' => $reportTo . ' 00:00:00']);
    $reportInterventions = $interventionSummary->fetch();
    $resolutionSummary = $pdo->prepare(
        "SELECT COUNT(*) resolved_count,
                COALESCE(AVG(TIMESTAMPDIFF(SECOND,t.created_at,resolved.resolved_at)),0) average_resolution_seconds,
                COALESCE(SUM(resolved.resolved_at<=DATE_ADD(t.created_at,INTERVAL sla.resolution_minutes MINUTE)),0) sla_met
         FROM tickets t
         JOIN (
             SELECT ticket_id,MIN(created_at) resolved_at
             FROM ticket_history
             WHERE new_status='resolu'
             GROUP BY ticket_id
         ) resolved ON resolved.ticket_id=t.id
         JOIN sla_settings sla ON sla.priority=t.priority
         WHERE t.deleted_at IS NULL
           AND resolved.resolved_at>=:from_date
           AND resolved.resolved_at<DATE_ADD(:to_date,INTERVAL 1 DAY)"
    );
    $resolutionSummary->execute(['from_date' => $reportFrom . ' 00:00:00', 'to_date' => $reportTo . ' 00:00:00']);
    $reportResolution = $resolutionSummary->fetch();
    $reportSlaRate = (int) $reportResolution['resolved_count'] > 0
        ? round((int) $reportResolution['sla_met'] * 100 / (int) $reportResolution['resolved_count'], 2)
        : 0;
    $reportAverageSeconds = (int) round((float) $reportResolution['average_resolution_seconds']);
    $reportAverageResolution = $reportAverageSeconds < 3600
        ? (int) ceil($reportAverageSeconds / 60) . ' min'
        : intdiv($reportAverageSeconds, 3600) . ' h ' . str_pad((string) intdiv($reportAverageSeconds % 3600, 60), 2, '0', STR_PAD_LEFT);
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">ANALYSE</p><h1 class="h2 mb-1">Rapports et statistiques</h1><p class="text-muted mb-0">Calculs sur les tickets non supprimés. Le délai moyen va de la création au premier statut « résolu » ; le SLA mesure la part de ces résolutions dans le délai configuré.</p></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="?action=export&type=tickets">Exporter les tickets</a><a class="btn btn-outline-secondary" href="?action=export&type=ratings">Exporter les évaluations</a></div></div>
    <form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="reports"><div class="row g-3 align-items-end"><div class="col-sm-5"><label class="form-label" for="reportFrom">Du</label><input class="form-control" id="reportFrom" type="date" name="from" value="<?= e($reportFrom) ?>"></div><div class="col-sm-5"><label class="form-label" for="reportTo">Au</label><input class="form-control" id="reportTo" type="date" name="to" value="<?= e($reportTo) ?>"></div><div class="col-sm-2"><button class="btn btn-primary w-100">Analyser</button></div></div></div></form>
    <div class="row g-3 mb-4"><?php foreach ([['Tickets créés', $reportStats['total']], ['Résolus', $reportStats['resolu']], ['Taux de résolution', $reportStats['resolution_rate'] . '%'], ['Résolution moyenne', $reportAverageResolution], ['Respect du SLA', $reportSlaRate . '%'], ['Interventions', (int) $reportInterventions['total']] ] as [$label,$value]): ?><div class="col-6 col-xl-3"><article class="card admin-kpi h-100"><div class="card-body"><span><?= e($label) ?></span><strong class="admin-kpi-small"><?= e((string) $value) ?></strong></div></article></div><?php endforeach; ?></div>
    <div class="row g-4 mb-4"><div class="col-lg-7"><section class="card admin-card h-100"><div class="card-body"><h2 class="h5 mb-3">Évolution quotidienne</h2><div class="table-responsive"><table class="table admin-table mb-0"><thead><tr><th>Date</th><th>Créés</th><th>Ouverts</th><th>En cours</th><th>En attente</th><th>Résolus</th><th>Annulés</th></tr></thead><tbody><?php if (!$reportDaily): ?><tr><td colspan="7">Aucune donnée pour cette période.</td></tr><?php endif; ?><?php foreach ($reportDaily as $day): ?><tr><td><?= e(date('d/m/Y', strtotime($day['day']))) ?></td><td><?= (int) $day['total'] ?></td><td><?= (int) $day['ouvert'] ?></td><td><?= (int) $day['en_cours'] ?></td><td><?= (int) $day['en_attente'] ?></td><td><?= (int) $day['resolu'] ?></td><td><?= (int) $day['annule'] ?></td></tr><?php endforeach; ?></tbody></table></div></div></section></div>
      <div class="col-lg-5"><section class="card admin-card h-100"><div class="card-body"><h2 class="h5 mb-3">Priorités (12 derniers mois)</h2><?php foreach ($reportPriority as $row): ?><div class="admin-horizontal-row"><span><?= e(ucfirst($row['priority'])) ?></span><strong class="ms-auto"><?= (int) $row['total'] ?></strong></div><?php endforeach; ?><hr><h2 class="h5 mb-3">Catégories (période sélectionnée)</h2><?php foreach ($reportCategoryRows as $row): ?><div class="admin-horizontal-row"><span><?= e($row['name']) ?></span><strong class="ms-auto"><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div></section></div></div>
    <section class="card admin-card"><div class="card-body"><div class="admin-section-heading mb-3"><h2 class="h5 mb-0">Performance de l’équipe</h2><a href="?action=team">Équipe technique</a></div><div class="table-responsive"><table class="table admin-table mb-0"><thead><tr><th>Technicien</th><th>Tickets traités</th><th>Ouverts</th><th>En cours</th><th>Résolus</th><th>Annulés</th></tr></thead><tbody><?php foreach ($reportTech as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= (int) $row['total'] ?></td><td><?= (int) $row['ouvert'] ?></td><td><?= (int) $row['en_cours'] ?></td><td><?= (int) $row['resolu'] ?></td><td><?= (int) $row['annule'] ?></td></tr><?php endforeach; ?></tbody></table></div></div></section>
    <?php $content = ob_get_clean();
} elseif ($action === 'activity' && $user['role'] === 'admin') {
    $title = 'Journal d’activité';
    $activitySearch = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $activityUser = is_string($_GET['user_id'] ?? null) ? trim($_GET['user_id']) : '';
    $validatedActivityUser = filter_var($activityUser, FILTER_VALIDATE_INT);
    $activityUser = $validatedActivityUser !== false && $validatedActivityUser > 0 ? (string) $validatedActivityUser : '';
    $activityFrom = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '';
    $activityTo = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '';
    if (($activityFrom !== '' && !valid_date($activityFrom)) || ($activityTo !== '' && !valid_date($activityTo)) || ($activityFrom !== '' && $activityTo !== '' && $activityFrom > $activityTo)) {
        flash('danger', 'La période sélectionnée est invalide.');
        $activityFrom = $activityTo = '';
    }
    $activityPage = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
    $activityWhere = [];
    $activityParams = [];
    if ($activitySearch !== '') {
        $activityWhere[] = '(a.action LIKE :action_query OR a.details LIKE :details_query OR u.name LIKE :name_query)';
        $activityParams += ['action_query' => '%' . $activitySearch . '%', 'details_query' => '%' . $activitySearch . '%', 'name_query' => '%' . $activitySearch . '%'];
    }
    if ($activityUser !== '') {
        $activityWhere[] = 'a.user_id=:activity_user';
        $activityParams['activity_user'] = $activityUser;
    }
    if ($activityFrom !== '') {
        $activityWhere[] = 'a.created_at>=:activity_from';
        $activityParams['activity_from'] = $activityFrom . ' 00:00:00';
    }
    if ($activityTo !== '') {
        $activityWhere[] = 'a.created_at<DATE_ADD(:activity_to,INTERVAL 1 DAY)';
        $activityParams['activity_to'] = $activityTo . ' 00:00:00';
    }
    $activityWhereSql = $activityWhere ? ' WHERE ' . implode(' AND ', $activityWhere) : '';
    $pdo = \App\Database::connection();
    $activityBase = ' FROM activity_log a LEFT JOIN users u ON u.id=a.user_id' . $activityWhereSql;
    $activityCount = $pdo->prepare('SELECT COUNT(*)' . $activityBase);
    $activityCount->execute($activityParams);
    $activityTotal = (int) $activityCount->fetchColumn();
    $activityPages = max(1, (int) ceil($activityTotal / 25));
    $activityPage = min($activityPage, $activityPages);
    $activityStatement = $pdo->prepare('SELECT a.id,a.user_id,a.action,a.details,a.created_at,u.name' . $activityBase . ' ORDER BY a.created_at DESC,a.id DESC LIMIT 25 OFFSET ' . (($activityPage - 1) * 25));
    $activityStatement->execute($activityParams);
    $activity = $activityStatement->fetchAll();
    $activityUsers = $pdo->query('SELECT id,name FROM users ORDER BY name')->fetchAll();
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">TRAÇABILITÉ</p><h1 class="h2 mb-1">Journal d’activité</h1><p class="text-muted mb-0"><?= $activityTotal ?> événement(s) · journal en lecture seule.</p></div></div>
    <form method="get" class="card admin-card mb-4"><div class="card-body"><input type="hidden" name="action" value="activity"><div class="row g-3 align-items-end"><div class="col-md-4"><label class="form-label" for="activitySearch">Recherche</label><input class="form-control" id="activitySearch" name="q" value="<?= e($activitySearch) ?>" placeholder="Action, détail ou utilisateur"></div><div class="col-sm-6 col-md-3"><label class="form-label" for="activityUser">Utilisateur</label><select class="form-select" id="activityUser" name="user_id"><option value="">Tous</option><?php foreach ($activityUsers as $item): ?><option value="<?= (int) $item['id'] ?>" <?= $activityUser === (string) $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></div><div class="col-sm-6 col-md-2"><label class="form-label" for="activityFrom">Du</label><input class="form-control" id="activityFrom" type="date" name="from" value="<?= e($activityFrom) ?>"></div><div class="col-sm-6 col-md-2"><label class="form-label" for="activityTo">Au</label><input class="form-control" id="activityTo" type="date" name="to" value="<?= e($activityTo) ?>"></div><div class="col-sm-6 col-md-1"><button class="btn btn-primary w-100">OK</button></div></div></div></form>
    <section class="card admin-card"><div class="table-responsive"><table class="table admin-table align-middle mb-0"><thead><tr><th>Date et heure</th><th>Utilisateur</th><th>Action</th><th>Détails</th></tr></thead><tbody><?php if (!$activity): ?><tr><td colspan="4" class="admin-empty">Aucun événement trouvé.</td></tr><?php endif; ?><?php foreach ($activity as $row): ?><tr><td><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></td><td><?= e($row['name'] ?? 'Système') ?></td><td><strong><?= e($row['action']) ?></strong></td><td><?= e($row['details'] ?? '') ?></td></tr><?php endforeach; ?></tbody></table></div></section>
    <?php if ($activityPages > 1): ?><nav class="mt-4" aria-label="Pagination du journal"><ul class="pagination justify-content-center"><?php for ($page = 1; $page <= $activityPages; $page++): ?><li class="page-item <?= $activityPage === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action'=>'activity','q'=>$activitySearch,'user_id'=>$activityUser,'from'=>$activityFrom,'to'=>$activityTo,'page'=>$page])) ?>"><?= $page ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'performance' && $user['role'] === 'admin') {
    $title = 'Performances'; $pdo = \App\Database::connection();
    $performance = $pdo->query("SELECT u.id,u.name,COUNT(t.id) assigned_count,SUM(t.status='resolu') resolved_count FROM users u LEFT JOIN tickets t ON t.technician_id=u.id AND t.deleted_at IS NULL WHERE u.role='technician' AND u.is_active=1 GROUP BY u.id,u.name ORDER BY u.name")->fetchAll();
    ob_start(); ?><h1 class="mb-4">Performances des techniciens</h1><div class="table-responsive"><table class="table"><thead><tr><th>Technicien</th><th>Tickets attribués</th><th>Résolus</th></tr></thead><tbody><?php foreach($performance as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= $row['assigned_count'] ?></td><td><?= $row['resolved_count'] ?: 0 ?></td></tr><?php endforeach; ?></tbody></table></div><?php $content = ob_get_clean();
} elseif ($action === 'settings' && $user['role'] === 'admin') {
    $title = 'Paramètres'; $pdo = \App\Database::connection(); $settings = $pdo->query('SELECT setting_key,setting_value FROM app_settings')->fetchAll(); $values = []; foreach($settings as $setting){$values[$setting['setting_key']]=$setting['setting_value'];}
    ob_start(); ?>
    <div class="admin-page-heading"><div><p class="admin-eyebrow mb-1">CONFIGURATION</p><h1 class="h2 mb-1">Paramètres généraux</h1><p class="text-muted mb-0">Les réglages déjà pris en charge par l’application sont regroupés ici.</p></div></div>
    <div class="row g-3 mb-4">
      <div class="col-md-6"><a class="admin-config-link" href="?action=categories"><span aria-hidden="true">▦</span><span><strong>Catégories de tickets</strong><small>Créer, modifier et gérer les catégories existantes.</small></span><b aria-hidden="true">→</b></a></div>
      <div class="col-md-6"><a class="admin-config-link" href="?action=sla"><span aria-hidden="true">◷</span><span><strong>Règles SLA</strong><small>Configurer les délais de première réponse et de résolution.</small></span><b aria-hidden="true">→</b></a></div>
    </div>
    <section class="card admin-card"><div class="card-body"><h2 class="h5 mb-3">Informations de l’application</h2><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="settings"><label class="form-label" for="settingAppName">Nom de l’application</label><input class="form-control mb-3" id="settingAppName" name="app_name" value="<?= e($values['app_name'] ?? APP_NAME) ?>"><label class="form-label" for="settingSupportEmail">E-mail support</label><input class="form-control mb-3" id="settingSupportEmail" type="email" name="support_email" value="<?= e($values['support_email'] ?? '') ?>"><label class="form-label" for="settingTicketPrefix">Préfixe des tickets</label><input class="form-control mb-3" id="settingTicketPrefix" name="ticket_prefix" value="<?= e($values['ticket_prefix'] ?? 'HD') ?>"><button class="btn btn-primary">Enregistrer les paramètres</button></form></div></section>
    <?php $content = ob_get_clean();
} elseif ($action === 'technician-assets' && $user['role'] === 'technician') {
    $title = 'Matériel';
    $assetQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $assetsInstalled = Asset::isInstalled();
    $equipment = $assetsInstalled ? Asset::technicianSearch($assetQuery) : [];
    ob_start(); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><p class="technician-eyebrow mb-1">PARC INFORMATIQUE</p><h1 class="h2 mb-1">Matériel</h1><p class="text-muted mb-0">Consultation et signalement des équipements défectueux.</p></div></div>
    <?php if (!$assetsInstalled): ?><div class="alert alert-warning">Le module matériel n’est pas installé dans cette base de données.</div>
    <?php else: ?>
      <form method="get" class="card technician-card mb-4"><div class="card-body"><input type="hidden" name="action" value="technician-assets"><div class="row g-2 align-items-end"><div class="col-md-9"><label class="form-label" for="equipmentSearch">Rechercher un équipement</label><input class="form-control" id="equipmentSearch" name="q" value="<?= e($assetQuery) ?>" placeholder="Nom, marque, modèle ou numéro d’inventaire"></div><div class="col-md-3"><button class="btn btn-outline-primary w-100">Rechercher</button></div></div></div></form>
      <?php if (!$equipment): ?><p class="technician-empty-state">Aucun équipement trouvé.</p><?php else: ?><div class="row g-3"><?php foreach ($equipment as $item): ?><div class="col-md-6 col-xl-4"><article class="card technician-card h-100"><div class="card-body"><div class="d-flex justify-content-between gap-2"><h2 class="h5"><?= e($item['name']) ?></h2><span class="badge text-bg-<?= $item['status'] === 'repair' ? 'warning' : 'secondary' ?>"><?= e(Asset::statuses()[$item['status']] ?? $item['status']) ?></span></div><p class="text-muted"><?= e(Asset::categories()[$item['category']] ?? $item['category']) ?><?php if ($item['brand'] || $item['model']): ?> · <?= e(trim(($item['brand'] ?? '') . ' ' . ($item['model'] ?? ''))) ?><?php endif; ?></p><?php if ($item['inventory_number']): ?><p class="small">Inventaire : <?= e($item['inventory_number']) ?></p><?php endif; ?><a class="btn btn-sm btn-outline-primary" href="?action=technician-asset&id=<?= (int) $item['id'] ?>">Détail et historique</a></div></article></div><?php endforeach; ?></div><?php endif; ?>
    <?php endif; ?>
    <?php $content = ob_get_clean();
} elseif ($action === 'technician-asset' && $user['role'] === 'technician') {
    $assetId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    $asset = $assetId !== false && $assetId > 0 ? Asset::findForTechnician((int) $assetId) : null;
    if (!$asset) {
        http_response_code(404);
        exit('Équipement introuvable.');
    }
    $title = 'Matériel · ' . $asset['name'];
    $assetHistory = Asset::history((int) $asset['id']);
    ob_start(); ?>
    <p class="technician-eyebrow mb-1"><a href="?action=technician-assets">← Retour au matériel</a></p><div class="d-flex flex-wrap justify-content-between gap-3 mb-4"><div><h1 class="h2 mb-1"><?= e($asset['name']) ?></h1><p class="text-muted mb-0"><?= e(Asset::categories()[$asset['category']] ?? $asset['category']) ?></p></div><span class="badge text-bg-<?= $asset['status'] === 'repair' ? 'warning' : 'secondary' ?> align-self-start"><?= e(Asset::statuses()[$asset['status']] ?? $asset['status']) ?></span></div>
    <section class="card technician-card mb-4"><div class="card-body"><h2 class="h5">Informations de l’équipement</h2><dl class="row mb-0"><?php foreach (['brand' => 'Marque', 'model' => 'Modèle', 'serial_number' => 'N° de série', 'inventory_number' => 'N° d’inventaire', 'location' => 'Emplacement', 'description' => 'Description'] as $field => $label): ?><?php if (!empty($asset[$field])): ?><dt class="col-sm-3"><?= e($label) ?></dt><dd class="col-sm-9"><?= nl2br(e($asset[$field])) ?></dd><?php endif; ?><?php endforeach; ?><dt class="col-sm-3">Mis à jour le</dt><dd class="col-sm-9"><?= e(date('d/m/Y H:i', strtotime($asset['updated_at']))) ?></dd></dl></div></section>
    <?php if ($asset['status'] !== 'archived'): ?><form method="post" class="card technician-card mb-4"><div class="card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="asset-report"><input type="hidden" name="id" value="<?= (int) $asset['id'] ?>"><h2 class="h5">Signaler un matériel défectueux</h2><label class="form-label" for="assetIssue">Description du problème</label><textarea class="form-control mb-3" id="assetIssue" name="description" rows="4" maxlength="4500" required></textarea><button class="btn btn-warning">Enregistrer le signalement</button></div></form><?php endif; ?>
    <section class="card technician-card"><div class="card-body"><h2 class="h5">Historique du matériel</h2><?php if (!$assetHistory): ?><p class="text-muted mb-0">Aucun événement enregistré.</p><?php else: ?><ol class="mb-0"><?php foreach ($assetHistory as $event): ?><li class="mb-3"><strong><?= e($event['event_type']) ?></strong><span class="d-block small text-muted"><?= e($event['actor_name'] ?? 'Compte inconnu') ?> · <?= e(date('d/m/Y H:i', strtotime($event['created_at']))) ?></span><?php if (!empty($event['details'])): ?><p class="mb-0"><?= nl2br(e($event['details'])) ?></p><?php endif; ?></li><?php endforeach; ?></ol><?php endif; ?></div></section>
    <?php $content = ob_get_clean();
} elseif ($action === 'assets' && $user['role'] === 'admin') {
    $title = 'Parc informatique';
    ob_start();
    if (!Asset::isInstalled()): ?>
      <section class="card admin-card"><div class="card-body"><h1 class="h3">Parc informatique</h1><p class="mb-0">Le module n’est pas encore installé dans cette base. La migration additive doit d’abord être examinée et exécutée.</p></div></section>
    <?php else:
        $filters = [
            'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
            'category' => is_string($_GET['category'] ?? null) ? $_GET['category'] : '',
            'status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : '',
            'assigned_user_id' => is_string($_GET['assigned_user_id'] ?? null) ? $_GET['assigned_user_id'] : '',
        ];
        if (!isset(Asset::categories()[$filters['category']])) $filters['category'] = '';
        if (!isset(Asset::statuses()[$filters['status']])) $filters['status'] = '';
        if ($filters['assigned_user_id'] !== '' && filter_var($filters['assigned_user_id'], FILTER_VALIDATE_INT) === false) {
            $filters['assigned_user_id'] = '';
        }
        $pageInput = is_string($_GET['page'] ?? null) ? filter_var($_GET['page'], FILTER_VALIDATE_INT) : false;
        $assetPage = $pageInput === false ? 1 : max(1, $pageInput);
        $assetResults = Asset::search($filters, $assetPage);
        $assetPage = min($assetPage, $assetResults['pages']);
        $assetStats = Asset::stats();
        $assetUsers = Asset::activeUsers();
        $editId = is_string($_GET['edit'] ?? null) ? filter_var($_GET['edit'], FILTER_VALIDATE_INT) : false;
        $assetDraft = $editId ? Asset::find($editId) : null;
        $editingAsset = $assetDraft !== null && $assetDraft['status'] !== 'archived';
        if (!$editingAsset) {
            $assetDraft = [
                'name' => '', 'category' => '', 'brand' => '', 'model' => '',
                'serial_number' => '', 'inventory_number' => '', 'purchased_on' => '',
                'purchase_price' => '', 'warranty_until' => '', 'status' => 'available',
                'location' => '', 'assigned_user_id' => null, 'description' => '',
            ];
        }
        $assetFormAction = $editingAsset ? 'asset-update' : 'asset-create';
        $statusLabels = Asset::statuses();
        $categoryLabels = Asset::categories(); ?>
      <div class="admin-page-heading"><div><h1 class="h2 mb-1">Parc informatique</h1><p class="text-muted mb-0">Gérez les équipements et consultez leur historique.</p></div></div>
      <div class="row g-2 mb-4">
        <?php foreach ([
            'total' => 'Total',
            'available' => 'Disponibles',
            'assigned' => 'Attribués',
            'repair' => 'En réparation',
            'out_of_service' => 'Hors service',
        ] as $statKey => $statLabel): ?>
          <div class="col-6 col-lg"><div class="card admin-card"><div class="card-body py-3"><span class="d-block text-muted small"><?= e($statLabel) ?></span><strong><?= (int) ($assetStats[$statKey] ?? 0) ?></strong></div></div></div>
        <?php endforeach; ?>
      </div>
      <section class="card admin-card mb-4"><div class="card-body">
        <h2 class="h5"><?= $editingAsset ? 'Modifier un équipement' : 'Ajouter un équipement' ?></h2>
        <form method="post" class="row g-3">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= e($assetFormAction) ?>">
          <?php if ($editingAsset): ?><input type="hidden" name="id" value="<?= (int) $assetDraft['id'] ?>"><?php endif; ?>
          <div class="col-md-6"><label class="form-label" for="assetName">Nom</label><input class="form-control" id="assetName" name="name" maxlength="150" value="<?= e($assetDraft['name']) ?>" required></div>
          <div class="col-md-6"><label class="form-label" for="assetCategory">Catégorie</label><select class="form-select" id="assetCategory" name="category" required><option value="">Choisir</option><?php foreach ($categoryLabels as $categoryKey => $categoryLabel): ?><option value="<?= e($categoryKey) ?>" <?= $assetDraft['category'] === $categoryKey ? 'selected' : '' ?>><?= e($categoryLabel) ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetBrand">Marque</label><input class="form-control" id="assetBrand" name="brand" maxlength="100" value="<?= e($assetDraft['brand'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetModel">Modèle</label><input class="form-control" id="assetModel" name="model" maxlength="100" value="<?= e($assetDraft['model'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetSerial">Numéro de série</label><input class="form-control" id="assetSerial" name="serial_number" maxlength="150" value="<?= e($assetDraft['serial_number'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetInventory">Numéro d’inventaire</label><input class="form-control" id="assetInventory" name="inventory_number" maxlength="100" value="<?= e($assetDraft['inventory_number'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetPurchaseDate">Date d’achat</label><input class="form-control" id="assetPurchaseDate" type="date" name="purchased_on" value="<?= e($assetDraft['purchased_on'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetPurchasePrice">Prix d’achat (facultatif)</label><input class="form-control" id="assetPurchasePrice" type="number" min="0" max="99999999.99" step="0.01" name="purchase_price" value="<?= e($assetDraft['purchase_price'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetWarranty">Fin de garantie</label><input class="form-control" id="assetWarranty" type="date" name="warranty_until" value="<?= e($assetDraft['warranty_until'] ?? '') ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label" for="assetStatus">État</label><select class="form-select" id="assetStatus" name="status"><?php foreach ($statusLabels as $statusKey => $statusLabel): if ($statusKey === 'archived') continue; ?><option value="<?= e($statusKey) ?>" <?= $assetDraft['status'] === $statusKey ? 'selected' : '' ?>><?= e($statusLabel) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label" for="assetLocation">Localisation</label><input class="form-control" id="assetLocation" name="location" maxlength="150" value="<?= e($assetDraft['location'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label" for="assetAssignedUser">Utilisateur associé</label><select class="form-select" id="assetAssignedUser" name="assigned_user_id"><option value="">Aucun</option><?php foreach ($assetUsers as $assetUser): ?><option value="<?= (int) $assetUser['id'] ?>" <?= (int) ($assetDraft['assigned_user_id'] ?? 0) === (int) $assetUser['id'] ? 'selected' : '' ?>><?= e($assetUser['name']) ?> · <?= e($assetUser['email']) ?></option><?php endforeach; ?></select><small class="form-text">Pour l’état « Attribué », choisissez un utilisateur.</small></div>
          <div class="col-12"><label class="form-label" for="assetDescription">Description</label><textarea class="form-control" id="assetDescription" name="description" rows="3" maxlength="10000"><?= e($assetDraft['description'] ?? '') ?></textarea></div>
          <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><?= $editingAsset ? 'Enregistrer' : 'Ajouter au parc' ?></button><?php if ($editingAsset): ?><a class="btn btn-outline-secondary" href="?action=assets">Annuler</a><?php endif; ?></div>
        </form>
      </div></section>
      <form method="get" class="card admin-card mb-3"><div class="card-body"><input type="hidden" name="action" value="assets"><div class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label" for="assetSearch">Recherche</label><input class="form-control" id="assetSearch" name="q" value="<?= e($filters['q']) ?>" placeholder="Nom, modèle ou numéro"></div>
        <div class="col-sm-6 col-md-2"><label class="form-label" for="assetFilterCategory">Catégorie</label><select class="form-select" id="assetFilterCategory" name="category"><option value="">Toutes</option><?php foreach ($categoryLabels as $categoryKey => $categoryLabel): ?><option value="<?= e($categoryKey) ?>" <?= $filters['category'] === $categoryKey ? 'selected' : '' ?>><?= e($categoryLabel) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-6 col-md-2"><label class="form-label" for="assetFilterStatus">État</label><select class="form-select" id="assetFilterStatus" name="status"><option value="">Tous</option><?php foreach ($statusLabels as $statusKey => $statusLabel): ?><option value="<?= e($statusKey) ?>" <?= $filters['status'] === $statusKey ? 'selected' : '' ?>><?= e($statusLabel) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-6 col-md-2"><label class="form-label" for="assetFilterUser">Utilisateur</label><select class="form-select" id="assetFilterUser" name="assigned_user_id"><option value="">Tous</option><?php foreach ($assetUsers as $assetUser): ?><option value="<?= (int) $assetUser['id'] ?>" <?= $filters['assigned_user_id'] === (string) $assetUser['id'] ? 'selected' : '' ?>><?= e($assetUser['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-6 col-md-2"><button class="btn btn-primary w-100">Rechercher</button></div>
      </div></div></form>
      <section class="card admin-card"><div class="table-responsive"><table class="table admin-table align-middle mb-0"><thead><tr><th>Équipement</th><th>Catégorie</th><th>État</th><th>Utilisateur</th><th>Modifié</th><th></th></tr></thead><tbody>
        <?php if (!$assetResults['items']): ?><tr><td class="admin-empty" colspan="6">Aucun équipement trouvé. Ajoutez un équipement ou modifiez les filtres.</td></tr><?php endif; ?>
        <?php foreach ($assetResults['items'] as $assetRow): ?><tr><td><a href="?action=asset&id=<?= (int) $assetRow['id'] ?>"><strong><?= e($assetRow['name']) ?></strong></a><small class="d-block text-muted">#<?= (int) $assetRow['id'] ?><?php if ($assetRow['inventory_number']): ?> · <?= e($assetRow['inventory_number']) ?><?php endif; ?></small></td><td><?= e($categoryLabels[$assetRow['category']] ?? $assetRow['category']) ?></td><td><?= e($statusLabels[$assetRow['status']] ?? $assetRow['status']) ?></td><td><?= e($assetRow['assigned_user_name'] ?? '—') ?></td><td><?= e(date('d/m/Y', strtotime($assetRow['updated_at']))) ?></td><td><a class="btn btn-sm btn-outline-secondary" href="?action=assets&edit=<?= (int) $assetRow['id'] ?>">Modifier</a></td></tr><?php endforeach; ?>
      </tbody></table></div></section>
      <?php if ($assetResults['pages'] > 1): ?><nav class="mt-3" aria-label="Pagination du parc"><ul class="pagination justify-content-center"><?php for ($pageNumber = 1; $pageNumber <= $assetResults['pages']; $pageNumber++): ?><li class="page-item <?= $assetPage === $pageNumber ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(['action'=>'assets','q'=>$filters['q'],'category'=>$filters['category'],'status'=>$filters['status'],'assigned_user_id'=>$filters['assigned_user_id'],'page'=>$pageNumber])) ?>"><?= $pageNumber ?></a></li><?php endfor; ?></ul></nav><?php endif; ?>
    <?php endif;
    $content = ob_get_clean();
} elseif ($action === 'asset' && $user['role'] === 'admin') {
    $title = 'Détail équipement';
    ob_start();
    if (!Asset::isInstalled()): ?>
      <section class="card admin-card"><div class="card-body"><h1 class="h3">Détail équipement</h1><p class="mb-0">Le module n’est pas encore installé dans cette base.</p></div></section>
    <?php else:
        $assetDetail = Asset::find((int) ($_GET['id'] ?? 0));
        if (!$assetDetail) {
            http_response_code(404);
            exit('Équipement introuvable.');
        }
        $assetHistory = Asset::history((int) $assetDetail['id']);
        $assetTickets = Asset::ticketsForAsset((int) $assetDetail['id']);
        $assetInterventions = Asset::interventionsForAsset((int) $assetDetail['id']);
        $categoryLabels = Asset::categories();
        $statusLabels = Asset::statuses(); ?>
      <div class="admin-page-heading"><div><a class="small text-decoration-none" href="?action=assets">← Retour au parc</a><h1 class="h2 mt-2 mb-1"><?= e($assetDetail['name']) ?></h1><p class="text-muted mb-0"><?= e($categoryLabels[$assetDetail['category']] ?? $assetDetail['category']) ?> · <?= e($statusLabels[$assetDetail['status']] ?? $assetDetail['status']) ?></p></div><div class="d-flex gap-2"><?php if ($assetDetail['status'] !== 'archived'): ?><a class="btn btn-outline-primary" href="?action=assets&edit=<?= (int) $assetDetail['id'] ?>">Modifier</a><form method="post" onsubmit="return confirm('Archiver cet équipement ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="asset-archive"><input type="hidden" name="id" value="<?= (int) $assetDetail['id'] ?>"><button class="btn btn-outline-danger">Archiver</button></form><?php endif; ?></div></div>
      <section class="card admin-card mb-3"><div class="card-body"><h2 class="h5">Informations</h2><dl class="row mb-0">
        <dt class="col-sm-4">Marque / modèle</dt><dd class="col-sm-8"><?= e(trim(($assetDetail['brand'] ?? '') . ' ' . ($assetDetail['model'] ?? '')) ?: '—') ?></dd>
        <dt class="col-sm-4">Numéro de série</dt><dd class="col-sm-8"><?= e($assetDetail['serial_number'] ?? '—') ?></dd>
        <dt class="col-sm-4">Numéro d’inventaire</dt><dd class="col-sm-8"><?= e($assetDetail['inventory_number'] ?? '—') ?></dd>
        <dt class="col-sm-4">Acheté le</dt><dd class="col-sm-8"><?= e($assetDetail['purchased_on'] ?? '—') ?><?php if ($assetDetail['purchase_price'] !== null): ?> · <?= e(number_format((float) $assetDetail['purchase_price'], 2, ',', ' ')) ?> €<?php endif; ?></dd>
        <dt class="col-sm-4">Fin de garantie</dt><dd class="col-sm-8"><?= e($assetDetail['warranty_until'] ?? '—') ?></dd>
        <dt class="col-sm-4">Localisation</dt><dd class="col-sm-8"><?= e($assetDetail['location'] ?? '—') ?></dd>
        <dt class="col-sm-4">Utilisateur associé</dt><dd class="col-sm-8"><?= e($assetDetail['assigned_user_name'] ?? '—') ?></dd>
        <dt class="col-sm-4">Description</dt><dd class="col-sm-8"><?= nl2br(e($assetDetail['description'] ?? '—')) ?></dd>
      </dl></div></section>
      <section class="card admin-card mb-3"><div class="card-body"><h2 class="h5">Tickets associés</h2><?php if (!$assetTickets): ?><p class="mb-0 text-muted">Aucun ticket associé.</p><?php else: ?><ul class="list-group list-group-flush"><?php foreach ($assetTickets as $assetTicket): ?><li class="list-group-item px-0"><a href="?action=ticket&id=<?= (int) $assetTicket['id'] ?>">#<?= (int) $assetTicket['id'] ?> · <?= e($assetTicket['title']) ?></a><span class="ms-2 text-muted"><?= e(ucfirst(str_replace('_', ' ', $assetTicket['status']))) ?></span></li><?php endforeach; ?></ul><?php endif; ?></div></section>
      <section class="card admin-card mb-3"><div class="card-body"><h2 class="h5">Interventions associées</h2><?php if (!$assetInterventions): ?><p class="mb-0 text-muted">Aucune intervention sur les tickets associés.</p><?php else: ?><ul class="mb-0"><?php foreach ($assetInterventions as $assetIntervention): ?><li><strong><?= e($assetIntervention['ticket_title']) ?></strong> · <?= e($assetIntervention['technician_name']) ?> · <?= e(date('d/m/Y H:i', strtotime($assetIntervention['occurred_at']))) ?></li><?php endforeach; ?></ul><?php endif; ?></div></section>
      <section class="card admin-card"><div class="card-body"><h2 class="h5">Historique</h2><?php if (!$assetHistory): ?><p class="mb-0 text-muted">Aucun événement enregistré.</p><?php else: ?><ol class="mb-0 ps-3"><?php foreach ($assetHistory as $historyRow): ?><li class="mb-2"><strong><?= e($historyRow['details']) ?></strong><span class="d-block small text-muted"><?= e($historyRow['actor_name'] ?? 'Compte supprimé') ?> · <?= e(date('d/m/Y H:i', strtotime($historyRow['created_at']))) ?><?php if ($historyRow['old_user_name'] || $historyRow['new_user_name']): ?> · <?= e($historyRow['old_user_name'] ?? '—') ?> → <?= e($historyRow['new_user_name'] ?? '—') ?><?php endif; ?></span></li><?php endforeach; ?></ol><?php endif; ?></div></section>
    <?php endif;
    $content = ob_get_clean();
} elseif ($action === 'ticket') {
    $ticket = Ticket::find((int) ($_GET['id'] ?? 0), $user);
    if (!$ticket) { http_response_code(404); exit('Ticket introuvable.'); }
    $title = 'Ticket #' . $ticket['id'];
    $comments = Ticket::commentsForUser((int) $ticket['id'], $user);
    $technicians = \App\Database::connection()
        ->query("SELECT id,name FROM users WHERE role='technician' AND is_active=1 ORDER BY name")
        ->fetchAll();
    $technicianWorkload = [];
    if ($user['role'] === 'admin') {
        $workloadRows = \App\Database::connection()->query(
            "SELECT technician_id,COUNT(*) active_count
             FROM tickets
             WHERE deleted_at IS NULL
               AND technician_id IS NOT NULL
               AND status IN ('ouvert','en_cours','en_attente')
             GROUP BY technician_id"
        )->fetchAll();
        foreach ($workloadRows as $workloadRow) {
            $technicianWorkload[(int) $workloadRow['technician_id']] = (int) $workloadRow['active_count'];
        }
    }
    $attachments = Attachment::forTicket((int) $ticket['id']);
    $pdo = \App\Database::connection();
    if ($user['role'] === 'employe') {
        $historySql = 'SELECT created_at,old_status,new_status FROM ticket_history WHERE ticket_id=? AND new_status IS NOT NULL ORDER BY created_at DESC';
    } else {
        $historySql = 'SELECT h.*,u.name FROM ticket_history h JOIN users u ON u.id=h.user_id WHERE h.ticket_id=? ORDER BY h.created_at DESC';
    }
    $historyStatement = $pdo->prepare($historySql);
    $historyStatement->execute([(int) $ticket['id']]);
    $history = $historyStatement->fetchAll();
    $rating = Rating::forTicket((int) $ticket['id']);
    $interventions = in_array($user['role'], ['technician', 'admin'], true)
        ? Intervention::forTicket((int) $ticket['id'], $user)
        : [];
    $phoneCalls = in_array($user['role'], ['technician', 'admin'], true)
        ? PhoneCall::forTicket((int) $ticket['id'], $user)
        : [];
    $pdoSla = \App\Database::connection()->prepare('SELECT * FROM sla_settings WHERE priority=?');
    $pdoSla->execute([$ticket['priority']]);
    $sla = $pdoSla->fetch();
    $suggestedArticles = $user['role'] === 'technician'
        ? Knowledge::search('', (int) $ticket['category_id'])
        : [];
    $assetModuleInstalled = Asset::isInstalled();
    $ticketAssets = $assetModuleInstalled ? Asset::forTicket((int) $ticket['id']) : [];
    $assetLinkOptions = $assetModuleInstalled && $user['role'] === 'admin'
    ? Asset::availableForLink((int) $ticket['id'])
        : [];
    ob_start(); ?>
    <?php if ($user['role'] === 'technician'): ?>
      <div class="mb-3"><a class="small text-decoration-none" href="?action=tickets">← Retour au centre des tickets</a><p class="technician-eyebrow mt-3 mb-1">Fiche d’intervention · Ticket #<?= (int) $ticket['id'] ?></p><div class="d-flex flex-wrap justify-content-between align-items-start gap-3"><h1 class="h2 mb-0"><?= e($ticket['title']) ?></h1><span class="technician-status technician-status-<?= e($ticket['status']) ?>"><?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span></div></div>
      <section class="card technician-card mb-3"><div class="card-body"><div class="row g-3 mb-3"><div class="col-sm-6 col-lg-3"><small class="text-muted d-block">Demandeur</small><strong><?= e($ticket['creator_name']) ?></strong></div><div class="col-sm-6 col-lg-3"><small class="text-muted d-block">Catégorie</small><strong><?= e($ticket['category_name']) ?></strong></div><div class="col-sm-6 col-lg-3"><small class="text-muted d-block">Priorité</small><span class="technician-priority technician-priority-<?= e(match ($ticket['priority']) {'urgente' => 'urgent', 'élevée' => 'high', 'faible' => 'low', default => 'normal'}) ?>"><?= e(ucfirst($ticket['priority'])) ?></span></div><div class="col-sm-6 col-lg-3"><small class="text-muted d-block">Technicien</small><strong><?= e($ticket['technician_name'] ?? 'À prendre en charge') ?></strong></div><div class="col-sm-6"><small class="text-muted d-block">Créé le</small><strong><?= e(date('d/m/Y à H:i', strtotime($ticket['created_at']))) ?></strong></div><div class="col-sm-6"><small class="text-muted d-block">Ancienneté</small><strong><?= max(0, (int) floor((time() - strtotime($ticket['created_at'])) / 86400)) ?> jour(s)</strong></div></div><hr><h2 class="h5">Description du problème</h2><p class="mb-0"><?= nl2br(e($ticket['description'])) ?></p></div></section>
    <?php else: ?>
      <div class="d-flex justify-content-between mb-3"><h1><?= e($ticket['title']) ?></h1><span class="badge text-bg-secondary"><?= e(str_replace('_',' ',$ticket['status'])) ?></span></div>
      <div class="card card-body mb-3"><p><?= nl2br(e($ticket['description'])) ?></p><small>Créé par <?= e($ticket['creator_name']) ?> · <?= e($ticket['priority']) ?> · <?= e($ticket['category_name']) ?></small></div>
    <?php endif; ?>
    <?php if ($ticketAssets || ($assetModuleInstalled && $user['role'] === 'admin')): ?>
      <section class="card card-body mb-3 <?= $user['role'] === 'technician' ? 'technician-card' : ($user['role'] === 'employe' ? 'employee-card' : 'admin-card') ?>"><h2 class="h5">Équipement concerné</h2>
        <?php if (!$ticketAssets): ?><p class="text-muted">Aucun équipement associé à ce ticket.</p><?php else: ?><ul class="mb-3"><?php foreach ($ticketAssets as $ticketAsset): ?><li><?= e($ticketAsset['name']) ?> · <?= e(Asset::categories()[$ticketAsset['category']] ?? $ticketAsset['category']) ?><?php if ($ticketAsset['inventory_number']): ?> · Inventaire <?= e($ticketAsset['inventory_number']) ?><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($user['role'] === 'admin' && $assetLinkOptions): ?><form method="post" class="row g-2 align-items-end"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="asset-ticket-link"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>"><div class="col-md-8"><label class="form-label" for="ticketAsset">Associer un équipement</label><select class="form-select" id="ticketAsset" name="asset_id" required><option value="">Choisir</option><?php foreach ($assetLinkOptions as $assetOption): ?><option value="<?= (int) $assetOption['id'] ?>"><?= e($assetOption['name']) ?><?php if ($assetOption['inventory_number']): ?> · <?= e($assetOption['inventory_number']) ?><?php endif; ?></option><?php endforeach; ?></select></div><div class="col-md-4"><button class="btn btn-outline-primary">Associer au ticket</button></div></form><?php elseif ($user['role'] === 'admin'): ?><p class="small text-muted mb-0">Aucun équipement disponible à associer.</p><?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if($sla): ?><div class="alert alert-light border">SLA : première réponse <?= (int)$sla['first_response_minutes'] ?> min · résolution <?= (int)$sla['resolution_minutes'] ?> min</div><?php endif; ?>
    <?php if ($suggestedArticles): ?><section class="card technician-card mb-4"><div class="card-body"><h2 class="h5">Ressources pour <?= e($ticket['category_name']) ?></h2><div class="row g-2"><?php foreach (array_slice($suggestedArticles, 0, 3) as $article): ?><div class="col-md-4"><a class="d-block p-3 rounded bg-light text-decoration-none" href="?action=knowledge&q=<?= rawurlencode($article['title']) ?>"><strong><?= e($article['title']) ?></strong><span class="d-block small text-muted mt-1">Consulter l’article</span></a></div><?php endforeach; ?></div></div></section><?php endif; ?>
    <?php if ($user['role'] === 'technician' && (int) ($ticket['technician_id'] ?? 0) === (int) $user['id']): ?>
    <form method="post" class="card card-body mb-4">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="intervention-save">
      <input type="hidden" name="id" value="<?= (int) $ticket['id'] ?>">
      <h2 class="h4">Ajouter un compte rendu d’intervention</h2>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label" for="interventionDate">Date et heure</label><input class="form-control" id="interventionDate" type="datetime-local" name="occurred_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="interventionDescription">Travail effectué</label><textarea class="form-control" id="interventionDescription" name="description" rows="3" maxlength="10000" required></textarea></div>
        <div class="col-md-6"><label class="form-label" for="interventionDiagnosis">Diagnostic</label><textarea class="form-control" id="interventionDiagnosis" name="diagnosis" rows="3" maxlength="10000" required></textarea></div>
        <div class="col-md-6"><label class="form-label" for="interventionSolution">Solution apportée</label><textarea class="form-control" id="interventionSolution" name="solution" rows="3" maxlength="10000" required></textarea></div>
        <div class="col-md-6"><label class="form-label" for="interventionResult">Résultat</label><textarea class="form-control" id="interventionResult" name="result" rows="3" maxlength="10000" required></textarea></div>
        <div class="col-12"><button class="btn btn-primary">Enregistrer l’intervention</button></div>
      </div>
    </form>
    <?php endif; ?>
    <?php if (in_array($user['role'], ['technician', 'admin'], true)): ?>
    <section class="card card-body mb-4">
      <h2 class="h4">Historique des interventions</h2>
      <?php if (!$interventions): ?><p class="mb-0">Aucune intervention enregistrée pour ce ticket.</p><?php endif; ?>
      <?php foreach ($interventions as $intervention): ?>
        <article class="border rounded p-3 mb-3">
          <div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= e($intervention['technician_name']) ?></strong><span>Intervention : <?= e($intervention['occurred_at']) ?> · Enregistré le <?= e($intervention['created_at']) ?></span></div>
          <p class="mb-1 mt-2"><strong>Travail effectué :</strong><br><?= nl2br(e($intervention['description'])) ?></p>
          <p class="mb-1"><strong>Diagnostic :</strong><br><?= nl2br(e($intervention['diagnosis'])) ?></p>
          <p class="mb-1"><strong>Solution :</strong><br><?= nl2br(e($intervention['solution'])) ?></p>
          <p class="mb-0"><strong>Résultat :</strong><br><?= nl2br(e($intervention['result'])) ?></p>
          <?php if ($user['role'] === 'technician' && (int) $intervention['technician_id'] === (int) $user['id']): ?>
          <details class="mt-3"><summary>Modifier mon compte rendu</summary>
            <form method="post" class="row g-3 mt-1">
              <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="intervention-update">
              <input type="hidden" name="id" value="<?= (int) $intervention['id'] ?>">
              <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
              <div class="col-md-6"><label class="form-label">Date et heure</label><input class="form-control" type="datetime-local" name="occurred_at" value="<?= e(date('Y-m-d\TH:i', strtotime($intervention['occurred_at']))) ?>" required></div>
              <div class="col-md-6"><label class="form-label">Travail effectué</label><textarea class="form-control" name="description" rows="3" maxlength="10000" required><?= e($intervention['description']) ?></textarea></div>
              <div class="col-md-6"><label class="form-label">Diagnostic</label><textarea class="form-control" name="diagnosis" rows="3" maxlength="10000" required><?= e($intervention['diagnosis']) ?></textarea></div>
              <div class="col-md-6"><label class="form-label">Solution apportée</label><textarea class="form-control" name="solution" rows="3" maxlength="10000" required><?= e($intervention['solution']) ?></textarea></div>
              <div class="col-md-6"><label class="form-label">Résultat</label><textarea class="form-control" name="result" rows="3" maxlength="10000" required><?= e($intervention['result']) ?></textarea></div>
              <div class="col-12"><button class="btn btn-outline-primary">Enregistrer les modifications</button></div>
            </form>
          </details>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </section>
    <section class="card card-body mb-4">
      <h2 class="h4">Appels associés</h2>
      <?php if (!$phoneCalls): ?><p class="mb-0">Aucun appel enregistré pour ce ticket.</p><?php endif; ?>
      <?php foreach ($phoneCalls as $call): ?>
        <article class="border rounded p-3 mb-3">
          <div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= e($call['direction'] === 'entrant' ? 'Appel entrant' : 'Appel sortant') ?> · <?= e($call['caller_name']) ?></strong><span><?= e($call['called_at']) ?><?php if ($call['duration_minutes'] !== null): ?> · <?= (int) $call['duration_minutes'] ?> min<?php endif; ?></span></div>
          <p class="small text-muted mb-2">Enregistré par <?= e($call['creator_name'] ?? 'Compte supprimé') ?> le <?= e($call['created_at']) ?></p>
          <?php if ($call['phone_number']): ?><p class="mb-1">Téléphone : <?= e($call['phone_number']) ?></p><?php endif; ?>
          <p class="mb-1 mt-2"><strong>Motif :</strong> <?= e($call['reason']) ?></p>
          <p class="mb-1"><strong>Résumé :</strong><br><?= nl2br(e($call['summary'])) ?></p>
          <p class="mb-0"><strong>Résultat :</strong><br><?= nl2br(e($call['outcome'])) ?></p>
        </article>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <?php if($user['role']==='employe' && $ticket['status']==='resolu'): ?>
      <?php if($rating): ?><div class="alert alert-info">Votre évaluation : <?= (int)$rating['rating'] ?>/5<?php if($rating['comment']): ?> — <?= e($rating['comment']) ?><?php endif; ?></div>
      <?php else: ?><form method="post" class="card card-body mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="rate-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><label class="form-label">Évaluer le technicien</label><select class="form-select mb-2" name="rating" required><?php for($i=1;$i<=5;$i++): ?><option value="<?= $i ?>"><?= $i ?> étoile<?= $i>1?'s':'' ?></option><?php endfor; ?></select><textarea class="form-control mb-2" name="comment" placeholder="Commentaire facultatif"></textarea><button class="btn btn-primary">Valider l’évaluation</button></form><?php endif; ?>
    <?php endif; ?>
    <?php if($user['role']==='technician' && $ticket['technician_id']===null): ?>
      <form method="post" class="mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="take-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><button class="btn btn-success">Prendre en charge</button></form>
    <?php endif; ?>
    <?php if(in_array($user['role'],['technician','admin'],true) && ($user['role']==='admin' || (int)$ticket['technician_id']===(int)$user['id'])): ?>
      <form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="status"><?php foreach(['ouvert','en_cours','en_attente','resolu','annule'] as $status): ?><option <?= $ticket['status']===$status?'selected':'' ?> value="<?= $status ?>"><?= str_replace('_',' ',e($status)) ?></option><?php endforeach; ?></select></div><button name="action" value="status" class="btn btn-primary col-md-2">Modifier le statut</button></form>
      <form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="priority"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option <?= $ticket['priority']===$priority?'selected':'' ?> value="<?= $priority ?>"><?= $priority ?></option><?php endforeach; ?></select></div><button class="btn btn-outline-primary col-md-2">Priorité</button></form>
      <?php if($user['role']==='technician'): ?><form method="post" class="row g-2 mb-3" onsubmit="return confirm('Libérer ce ticket ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="release-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><button class="btn btn-outline-warning">Libérer</button></form><form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="transfer-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="technician_id" required><?php foreach($technicians as $tech): ?><?php if((int)$tech['id']!=(int)$user['id']): ?><option value="<?= $tech['id'] ?>"><?= e($tech['name']) ?></option><?php endif; ?><?php endforeach; ?></select></div><div class="col-md-6"><input class="form-control" name="reason" maxlength="500" placeholder="Motif du transfert (facultatif)"></div><button class="btn btn-outline-secondary col-md-2">Transférer</button></form><?php endif; ?>
    <?php endif; ?>
    <?php if($user['role']==='admin'): ?>
      <form method="post" class="card card-body mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="admin-edit-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><label class="form-label">Titre</label><input class="form-control mb-2" name="title" value="<?= e($ticket['title']) ?>" required><label class="form-label">Description</label><textarea class="form-control mb-2" name="description" required><?= e($ticket['description']) ?></textarea><div class="row g-2"><select class="form-select col" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option <?= $ticket['priority']===$priority?'selected':'' ?> value="<?= $priority ?>"><?= $priority ?></option><?php endforeach; ?></select><select class="form-select col" name="category_id"><?php foreach(Category::all() as $category): ?><option <?= (int)$ticket['category_id']===(int)$category['id']?'selected':'' ?> value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><button class="btn btn-primary col">Modifier le ticket</button></div></form>
      <form method="post" class="mb-3" onsubmit="return confirm('Placer ce ticket dans la corbeille ? Ses données associées seront conservées.')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete-ticket"><input type="hidden" name="id" value="<?= (int) $ticket['id'] ?>"><button class="btn btn-danger">Supprimer le ticket</button></form>
      <form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="assign"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><label class="form-label" for="assignTechnician">Affecter à</label><select class="form-select" id="assignTechnician" name="technician_id"><option value="0">Non attribué</option><?php foreach($technicians as $tech): ?><option <?= (int)$ticket['technician_id']===(int)$tech['id']?'selected':'' ?> value="<?= (int) $tech['id'] ?>"><?= e($tech['name']) ?> · <?= (int) ($technicianWorkload[(int) $tech['id']] ?? 0) ?> ticket(s) actif(s)</option><?php endforeach; ?></select><small class="form-text">Charge calculée sur les tickets ouverts, en cours et en attente.</small></div><button class="btn btn-outline-primary col-md-2 align-self-end">Affecter</button></form>
    <?php endif; ?>
    <h2 class="h4">Commentaires publics</h2><?php foreach($comments as $comment): ?><div class="border rounded p-2 mb-2"><strong><?= e($comment['name']) ?></strong><?php if(!empty($comment['is_internal']) && $user['role'] !== 'employe'): ?><span class="badge text-bg-dark ms-2">Note interne</span><?php endif; ?><small class="text-muted"> · <?= e($comment['created_at']) ?></small><div><?= nl2br(e($comment['content'])) ?></div></div><?php endforeach; ?>
    <?php if ($user['role'] !== 'technician' || (int) ($ticket['technician_id'] ?? 0) === (int) $user['id']): ?><form method="post" class="mt-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="comment"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><textarea class="form-control mb-2" name="content" required placeholder="Ajouter un commentaire"></textarea><?php if(in_array($user['role'],['technician','admin'],true)): ?><select class="form-select mb-2" name="kind"><option value="public">Commentaire visible par l’employé</option><?php if($user['role']==='technician'): ?><option value="internal">Note interne</option><?php endif; ?></select><?php endif; ?><button class="btn btn-secondary">Envoyer</button></form><?php endif; ?>
    <h2 class="h4 mt-4">Pièces jointes</h2><?php if ($user['role'] === 'admin' || ($user['role'] === 'technician' && (int) ($ticket['technician_id'] ?? 0) === (int) $user['id'])): ?><form method="post" enctype="multipart/form-data" class="mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="upload"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><input class="form-control mb-2" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,.txt" required><button class="btn btn-outline-secondary">Ajouter</button></form><?php endif; ?><ul class="list-group mb-3"><?php foreach($attachments as $attachment): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($attachment['original_name']) ?></span><a href="?action=download&id=<?= $attachment['id'] ?>">Télécharger</a></li><?php endforeach; ?></ul>
    <h2 class="h4 mt-4"><?= $user['role'] === 'employe' ? 'Historique des statuts' : 'Historique' ?></h2><div class="table-responsive"><table class="table"><thead><tr><th>Date</th><?php if ($user['role'] !== 'employe'): ?><th>Utilisateur</th><th>Action</th><th>Ancien statut</th><?php endif; ?><th>Nouveau statut</th></tr></thead><tbody><?php foreach($history as $row): ?><tr><td><?= e($row['created_at']) ?></td><?php if ($user['role'] !== 'employe'): ?><td><?= e($row['name']) ?></td><td><?= e($row['action']) ?></td><td><?= e($row['old_status']) ?></td><?php endif; ?><td><?= e($row['new_status']) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php $content = ob_get_clean();
} else {
    $title = 'Page introuvable'; $content = '<h1>Page introuvable</h1>';
}
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light dark"><title><?= e($title) ?> - <?= APP_NAME ?></title><script>try{const theme=localStorage.getItem('helpdesk-theme');if(theme==='dark'||theme==='light')document.documentElement.dataset.theme=theme;}catch(error){}</script><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/css/app.css" rel="stylesheet"></head><body>
<?php if($user && $user['role'] === 'employe'): ?>
<div class="employee-layout">
  <input class="employee-menu-toggle" type="checkbox" id="employeeMenuToggle">
  <label class="employee-menu-button" for="employeeMenuToggle" aria-label="Ouvrir ou fermer le menu">Menu</label>
  <aside class="employee-sidebar" aria-label="Navigation employé">
    <a class="employee-brand" href="?action=dashboard"><span class="employee-brand-mark">H</span><span>HelpDesk <small>PRO</small></span></a>
    <p class="employee-sidebar-label">ESPACE EMPLOYÉ</p>
    <nav class="employee-nav">
      <a class="<?= $action === 'dashboard' ? 'active' : '' ?>" href="?action=dashboard"><span aria-hidden="true">⌂</span>Vue d’ensemble</a>
      <a class="<?= $action === 'tickets' || $action === 'ticket' ? 'active' : '' ?>" href="?action=tickets"><span aria-hidden="true">▤</span>Mes tickets</a>
      <a class="<?= $action === 'new-ticket' ? 'active' : '' ?>" href="?action=new-ticket"><span aria-hidden="true">＋</span>Créer un ticket</a>
      <a class="<?= in_array($action, ['approvals', 'approval-request'], true) ? 'active' : '' ?>" href="?action=approvals"><span aria-hidden="true">✓</span>Demandes d’approbation</a>
      <a class="<?= $action === 'my-assets' ? 'active' : '' ?>" href="?action=my-assets"><span aria-hidden="true">▣</span>Mon matériel</a>
      <a class="<?= $action === 'notifications' ? 'active' : '' ?>" href="?action=notifications"><span aria-hidden="true">♧</span>Notifications<?php $employeeNotificationCount = Notification::employeeUnreadCount((int) $user['id']); if ($employeeNotificationCount): ?><span class="employee-notification-count"><?= $employeeNotificationCount ?></span><?php endif; ?></a>
    </nav>
    <div class="employee-sidebar-bottom">
      <a class="<?= $action === 'profile' ? 'active' : '' ?>" href="?action=profile"><span aria-hidden="true">◉</span>Mon profil</a>
      <div class="employee-user-summary"><span class="employee-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><span class="text-truncate"><strong><?= e($user['name']) ?></strong><small>Employé</small></span></div>
      <form method="post" class="employee-logout-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button class="employee-logout" type="submit">Déconnexion <span aria-hidden="true">↗</span></button></form>
    </div>
  </aside>
  <div class="employee-main">
    <main class="employee-content">
      <?php if(!empty($_SESSION['flash'])): ?><div class="alert alert-<?= e($_SESSION['flash']['type']) ?>"><?= e($_SESSION['flash']['message']) ?></div><?php unset($_SESSION['flash']); endif; ?>
      <div class="employee-view"><?= $content ?></div>
    </main>
    <footer class="employee-footer">HelpDesk Pro · Support informatique</footer>
  </div>
</div>
<?php elseif($user && $user['role'] === 'admin'): ?>
<div class="admin-layout">
  <input class="employee-menu-toggle" type="checkbox" id="adminMenuToggle">
  <label class="employee-menu-button admin-menu-button" for="adminMenuToggle" aria-label="Ouvrir ou fermer le menu">Menu</label>
  <aside class="admin-sidebar" aria-label="Navigation administrateur">
    <a class="admin-brand" href="?action=dashboard"><span class="admin-brand-mark">H</span><span>HelpDesk <small>PRO</small></span></a>
    <p class="admin-sidebar-label">PRINCIPAL</p>
    <nav class="admin-nav">
      <a class="<?= $action === 'dashboard' ? 'active' : '' ?>" href="?action=dashboard"><span aria-hidden="true">⌂</span>Tableau de bord</a>
      <a class="<?= in_array($action, ['tickets', 'ticket', 'trash'], true) ? 'active' : '' ?>" href="?action=tickets"><span aria-hidden="true">▤</span>Tous les tickets</a>
      <a class="<?= $action === 'my-tickets' ? 'active' : '' ?>" href="?action=my-tickets"><span aria-hidden="true">✓</span>Mes tickets</a>
      <a class="<?= $action === 'users' ? 'active' : '' ?>" href="?action=users"><span aria-hidden="true">♙</span>Utilisateurs</a>
      <a class="<?= in_array($action, ['approval-requests', 'approval-request'], true) ? 'active' : '' ?>" href="?action=approval-requests"><span aria-hidden="true">✓</span>Demandes d’approbation</a>
      <a class="<?= in_array($action, ['team', 'performance'], true) ? 'active' : '' ?>" href="?action=team"><span aria-hidden="true">♧</span>Équipe technique</a>
      <a class="<?= in_array($action, ['assets', 'asset'], true) ? 'active' : '' ?>" href="?action=assets"><span aria-hidden="true">▣</span>Parc informatique</a>
      <p class="admin-sidebar-label">ANALYSE</p>
      <a class="<?= $action === 'reports' ? 'active' : '' ?>" href="?action=reports"><span aria-hidden="true">▥</span>Rapports et statistiques</a>
      <a class="<?= $action === 'activity' ? 'active' : '' ?>" href="?action=activity"><span aria-hidden="true">◷</span>Journal d’activité</a>
      <a class="<?= $action === 'security' ? 'active' : '' ?>" href="?action=security"><span aria-hidden="true">⛨</span>Sécurité</a>
      <a class="<?= $action === 'interventions' ? 'active' : '' ?>" href="?action=interventions"><span aria-hidden="true">✓</span>Interventions</a>
      <a class="<?= $action === 'phone-calls' ? 'active' : '' ?>" href="?action=phone-calls"><span aria-hidden="true">☎</span>Appels téléphoniques</a>
      <p class="admin-sidebar-label">CONFIGURATION</p>
      <a class="<?= in_array($action, ['settings', 'sla', 'categories'], true) ? 'active' : '' ?>" href="?action=settings"><span aria-hidden="true">⚙</span>Paramètres</a>
      <a class="<?= $action === 'profile' ? 'active' : '' ?>" href="?action=profile"><span aria-hidden="true">◉</span>Mon profil</a>
    </nav>
    <div class="admin-sidebar-bottom"><div class="admin-user-summary"><span class="admin-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><span><strong><?= e($user['name']) ?></strong><small>Administrateur</small></span></div><form method="post" class="employee-logout-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button class="admin-logout" type="submit">Déconnexion <span aria-hidden="true">↗</span></button></form></div>
  </aside>
  <div class="admin-main">
    <header class="admin-topbar"><div class="admin-topbar-context"><span class="admin-topbar-kicker">HELPDESK PRO</span><strong><?= e($title) ?></strong></div><div class="admin-topbar-actions"><a class="admin-topbar-link" href="?action=notifications" aria-label="Notifications"><span class="admin-topbar-label">Notifications</span><?php $adminNotificationCount = Notification::unreadCount((int) $user['id']); if ($adminNotificationCount): ?><span class="admin-topbar-count"><?= $adminNotificationCount ?></span><?php endif; ?></a><button type="button" class="admin-theme-toggle" id="themeToggle" aria-label="Activer le thème sombre"><span class="admin-topbar-label">Thème</span></button><a class="admin-topbar-link" href="?action=profile"><span class="admin-topbar-label">Profil</span></a></div></header>
    <main class="admin-content"><?php if(!empty($_SESSION['flash'])): ?><div class="alert alert-<?= e($_SESSION['flash']['type']) ?>"><?= e($_SESSION['flash']['message']) ?></div><?php unset($_SESSION['flash']); endif; ?><?= $content ?><footer class="admin-footer">HelpDesk Pro · Console d’administration</footer></main>
  </div>
</div>
<?php elseif($user && $user['role'] === 'technician'): ?>
<div class="employee-layout technician-layout">
  <input class="employee-menu-toggle" type="checkbox" id="technicianMenuToggle">
  <label class="employee-menu-button" for="technicianMenuToggle" aria-label="Ouvrir ou fermer le menu">Menu</label>
  <aside class="employee-sidebar" aria-label="Navigation technicien">
    <a class="employee-brand" href="?action=dashboard"><span class="employee-brand-mark">H</span><span>HelpDesk <small>PRO</small></span></a>
    <p class="employee-sidebar-label">ESPACE TECHNICIEN</p>
    <nav class="employee-nav">
      <a class="<?= $action === 'dashboard' ? 'active' : '' ?>" href="?action=dashboard"><span aria-hidden="true">⌂</span>Tableau de bord</a>
      <a class="<?= in_array($action, ['tickets', 'ticket'], true) ? 'active' : '' ?>" href="?action=tickets"><span aria-hidden="true">▤</span>Tous les tickets</a>
      <a class="<?= $action === 'my-tickets' ? 'active' : '' ?>" href="?action=my-tickets"><span aria-hidden="true">✓</span>Mes tickets</a>
      <a class="<?= in_array($action, ['interventions', 'intervention-save', 'phone-calls'], true) ? 'active' : '' ?>" href="?action=interventions"><span aria-hidden="true">✓</span>Interventions</a>
      <a class="<?= $action === 'technician-ratings' ? 'active' : '' ?>" href="?action=technician-ratings"><span aria-hidden="true">★</span>Mes évaluations</a>
      <a class="<?= in_array($action, ['technician-assets', 'technician-asset'], true) ? 'active' : '' ?>" href="?action=technician-assets"><span aria-hidden="true">▣</span>Matériel</a>
      <a class="<?= $action === 'messaging' ? 'active' : '' ?>" href="?action=messaging"><span aria-hidden="true">✉</span>Messagerie</a>
      <a class="<?= $action === 'notifications' ? 'active' : '' ?>" href="?action=notifications"><span aria-hidden="true">♧</span>Notifications<?php $technicianNotificationCount = Notification::unreadCount((int) $user['id']); if ($technicianNotificationCount): ?><span class="employee-notification-count"><?= $technicianNotificationCount ?></span><?php endif; ?></a>
      <a class="<?= $action === 'profile' ? 'active' : '' ?>" href="?action=profile"><span aria-hidden="true">◉</span>Mon profil</a>
    </nav>
    <div class="employee-sidebar-bottom">
      <div class="employee-user-summary"><span class="employee-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><span class="text-truncate"><strong><?= e($user['name']) ?></strong><small>Technicien</small></span></div>
      <form method="post" class="employee-logout-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button class="employee-logout" type="submit">Déconnexion <span aria-hidden="true">↗</span></button></form>
    </div>
  </aside>
  <div class="employee-main">
    <main class="employee-content technician-content">
      <?php if(!empty($_SESSION['flash'])): ?><div class="alert alert-<?= e($_SESSION['flash']['type']) ?>"><?= e($_SESSION['flash']['message']) ?></div><?php unset($_SESSION['flash']); endif; ?>
      <div class="technician-view"><?= $content ?></div>
    </main>
    <footer class="employee-footer">HelpDesk Pro · Espace support technique</footer>
  </div>
</div>
<?php elseif($user): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary"><div class="container"><a class="navbar-brand" href="?action=dashboard">HelpDesk Pro</a><button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"><span class="navbar-toggler-icon"></span></button><div class="collapse navbar-collapse" id="mainNav"><div class="ms-auto d-flex flex-wrap align-items-center gap-2 py-2 py-lg-0">
<?php if($user['role']==='admin'): ?><a class="text-white" href="?action=users">Utilisateurs</a><a class="text-white" href="?action=categories">Catégories</a><a class="text-white" href="?action=activity">Activités</a><a class="text-white" href="?action=performance">Performances</a><a class="text-white" href="?action=settings">Paramètres</a><?php endif; ?>
<?php if(in_array($user['role'], ['technician','admin'], true)): ?><a class="text-white" href="?action=interventions">Interventions</a><a class="text-white" href="?action=phone-calls">Appels</a><?php endif; ?>
<a class="text-white" href="?action=knowledge">FAQ</a>
<a class="text-white" href="?action=notifications">Notifications<?php $count=Notification::unreadCount((int)$user['id']); if($count): ?> <span class="badge text-bg-light text-primary"><?= $count ?></span><?php endif; ?></a><a class="text-white" href="?action=profile">Profil</a><span class="text-white"><?= e($user['name']) ?> · <form class="d-inline" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button type="submit" class="btn btn-link text-white p-0">Déconnexion</button></form></span></div></div></div></nav>
<?php endif; ?>
<?php if (!$user): ?><main class="container py-4"><?php if(!empty($_SESSION['flash'])): ?><div class="alert alert-<?= e($_SESSION['flash']['type']) ?>"><?= e($_SESSION['flash']['message']) ?></div><?php unset($_SESSION['flash']); endif; ?><?= $content ?></main>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
  const toggle = document.getElementById('themeToggle');
  if (!toggle) return;
  const applyTheme = (theme) => {
    document.documentElement.dataset.theme = theme;
    toggle.setAttribute('aria-label', theme === 'dark' ? 'Activer le thème clair' : 'Activer le thème sombre');
  };
  applyTheme(document.documentElement.dataset.theme || 'light');
  toggle.addEventListener('click', () => {
    const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    applyTheme(theme);
    try { localStorage.setItem('helpdesk-theme', theme); } catch (error) {}
  });
})();
</script>
</body></html>
