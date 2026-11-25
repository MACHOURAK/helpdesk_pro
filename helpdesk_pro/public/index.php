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
use App\Models\WorkTime;
use App\Models\Knowledge;

$action = $_POST['action'] ?? $_GET['action'] ?? (current_user() ? 'dashboard' : 'login');
$user = current_user();
if ($user) {
    $sessionAccount = User::find((int) $user['id']);
    if (!$sessionAccount || !(bool) $sessionAccount['is_active']) {
        $_SESSION = [];
        session_destroy();
        redirect('?action=login');
    }
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $account = User::findByEmail(trim($_POST['email'] ?? ''));
    if ($account && password_verify($_POST['password'] ?? '', $account['password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $account['id'], 'name' => $account['name'], 'role' => $account['role']];
        redirect('?action=dashboard');
    }
    flash('danger', 'Identifiants incorrects.');
    redirect('?action=login');
}
if ($action === 'logout') {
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
if ($action === 'create-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($title === '' || $description === '' || !in_array($_POST['priority'] ?? '', ['faible','normale','élevée','urgente'], true)) {
        flash('danger', 'Tous les champs obligatoires doivent être valides.');
    } else {
        $id = Ticket::create(['title' => $title, 'description' => $description, 'priority' => $_POST['priority'], 'user_id' => $user['id'], 'category_id' => (int) $_POST['category_id']]);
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
    Ticket::updateStatus($ticketId, $status, (int) $user['id']);
    if ($ticket['user_id']) Notification::add((int) $ticket['user_id'], $ticketId, 'status', 'Le statut de votre ticket #' . $ticketId . ' a changé.');
    Activity::add((int) $user['id'], 'Modification du statut', 'Ticket #' . $ticketId . ' : ' . $status);
    redirect('?action=ticket&id=' . (int) $_POST['id']);
}
if ($action === 'assign' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    Ticket::assign((int) $_POST['id'], (int) ($_POST['technician_id'] ?? 0), (int) $user['id']);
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
    if ($user['role'] === 'technician' && ($_POST['kind'] ?? 'public') === 'internal') {
        if ((int) ($ticket['technician_id'] ?? 0) !== (int) $user['id']) {
            http_response_code(403);
            exit('Accès refusé.');
        }
        Ticket::addInternalComment($ticketId, (int) $user['id'], $content);
    } else {
        Ticket::addComment($ticketId, (int) $user['id'], $content);
        if ($user['role'] === 'employe' && $ticket['technician_id']) {
            Notification::add((int) $ticket['technician_id'],$ticketId,'comment','L’employé a ajouté un commentaire au ticket #' . $ticketId . '.');
        } elseif ($user['role'] === 'technician') {
            Notification::add((int) $ticket['user_id'],$ticketId,'comment','Le technicien a répondu sur le ticket #' . $ticketId . '.');
        }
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
    if (!Ticket::setStatusByUser($id, (int) $user['id'], $status)) {
        flash('danger', 'Cette opération n’est pas autorisée.');
    } else {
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
    if (Ticket::transfer($id, (int) $user['id'], $to, (int) $user['id'])) {
        Notification::add($to, $id, 'transfer', 'Le ticket #' . $id . ' vous a été transféré.');
        flash('success', 'Ticket transféré.');
    } else flash('danger', 'Transfert impossible.');
    redirect('?action=ticket&id=' . $id);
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
    Ticket::updatePriority($id, $priority);
    Activity::add((int) $user['id'], 'Modification priorité', 'Ticket #' . $id . ' : ' . $priority);
    redirect('?action=ticket&id=' . $id);
}
if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $ticket = Ticket::find($id, $user);
    if (!$ticket) { http_response_code(403); exit('Accès refusé.'); }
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
    Notification::markRead((int) ($_POST['id'] ?? 0), (int) $user['id']);
    redirect('?action=notifications');
}
if ($action === 'notifications-read-all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    Notification::markAllRead((int) $user['id']);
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
if ($action === 'work-time' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'technician') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $operation = $_POST['operation'] ?? '';
    $ticket = Ticket::find($id,$user);
    if (!$ticket || (int) ($ticket['technician_id'] ?? 0) !== (int) $user['id']) {
        http_response_code(403); exit('Accès refusé.');
    }
    $ok = match($operation) {
        'start' => WorkTime::start($id,(int)$user['id']),
        'pause' => WorkTime::pause($id,(int)$user['id']),
        'resume' => WorkTime::resume($id,(int)$user['id']),
        'finish' => WorkTime::finish($id,(int)$user['id']),
        default => false,
    };
    flash($ok?'success':'danger',$ok?'Suivi du temps mis à jour.':'Opération de suivi impossible.');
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
if ($action === 'profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('danger', 'Informations personnelles invalides.');
    } elseif (!User::updatePersonalProfile((int) $user['id'], $name, $email)) {
        flash('danger', 'Cette adresse email est déjà utilisée.');
    } else {
        if ($password !== '') {
            if (strlen($password) < 8) flash('danger', 'Le mot de passe doit contenir 8 caractères.');
            else { User::updatePassword((int) $user['id'], $password); flash('success', 'Profil et mot de passe modifiés.'); }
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
        flash('success', 'Utilisateur créé.');
    }
    redirect('?action=users');
}
if ($action === 'create-category' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    if (trim($_POST['name'] ?? '') !== '') {
        Category::create(trim($_POST['name']), trim($_POST['description'] ?? ''));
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
    else flash('success', 'Catégorie modifiée.');
    redirect('?action=categories');
}
if ($action === 'delete-category' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    if (Category::deleteIfUnused((int) ($_POST['id'] ?? 0))) flash('success', 'Catégorie supprimée.');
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
if ($action === 'delete-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    Ticket::softDelete((int) $_POST['id']);
    flash('success', 'Ticket déplacé dans la corbeille.');
    redirect('?action=tickets');
}
if ($action === 'restore-ticket' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'admin') {
    verify_csrf();
    Ticket::restore((int) $_POST['id']);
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
if ($action === 'login') {
    ob_start(); ?>
    <div class="auth-card">
      <h1 class="h3 mb-4">Connexion à HelpDesk Pro</h1>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label class="form-label">Adresse email</label><input class="form-control mb-3" type="email" name="email" required>
        <label class="form-label">Mot de passe</label><input class="form-control mb-3" type="password" name="password" required>
        <button class="btn btn-primary w-100">Se connecter</button>
      </form>
    </div>
    <?php $content = ob_get_clean();
} elseif ($action === 'dashboard') {
    $title = 'Tableau de bord';
    $stats = Ticket::stats($user);
    ob_start(); ?>
    <div class="d-flex justify-content-between align-items-center mb-4"><h1>Tableau de bord</h1><a class="btn btn-primary" href="?action=new-ticket">Nouveau ticket</a></div>
    <div class="row g-3 mb-4"><?php foreach (['total'=>'Total','ouvert'=>'Ouverts','en_cours'=>'En cours','resolu'=>'Résolus','urgent'=>'Urgents'] as $key=>$label): ?><div class="col-md"><div class="card stat-card"><div class="card-body"><small><?= $label ?></small><strong><?= $stats[$key] ?? 0 ?></strong></div></div></div><?php endforeach; ?></div>
    <a class="btn btn-outline-primary" href="?action=tickets">Consulter les tickets</a>
    <?php $content = ob_get_clean();
} elseif ($action === 'tickets') {
    $title = 'Tickets';
    $filters = ['q'=>trim($_GET['q'] ?? ''),'status'=>$_GET['status'] ?? '','priority'=>$_GET['priority'] ?? '','category_id'=>$_GET['category_id'] ?? '','technician_id'=>$_GET['technician_id'] ?? ''];
    $result = Ticket::search($user, $filters, max(1, (int) ($_GET['page'] ?? 1)));
    $categories = Category::all(); $technicians = User::technicians();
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
        <?php if($user['role']==='admin'): ?><td><form method="post" onsubmit="return confirm('Supprimer ce ticket ? Les commentaires et l’historique seront conservés.')">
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
} elseif ($action === 'new-ticket') {
    $title = 'Nouveau ticket'; $categories = Category::all();
    ob_start(); ?><h1 class="mb-4">Créer un ticket</h1><form method="post" class="card card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create-ticket"><label class="form-label">Titre</label><input class="form-control mb-3" name="title" required><label class="form-label">Description</label><textarea class="form-control mb-3" name="description" rows="5" required></textarea><label class="form-label">Catégorie</label><select class="form-select mb-3" name="category_id" required><?php foreach($categories as $category): ?><option value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><label class="form-label">Priorité</label><select class="form-select mb-3" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option><?= $priority ?></option><?php endforeach; ?></select><button class="btn btn-primary">Créer le ticket</button></form><?php $content = ob_get_clean();
} elseif ($action === 'users' && $user['role'] === 'admin') {
    $title = 'Utilisateurs'; $users = User::all();
    $editUser = isset($_GET['edit']) ? User::find((int) $_GET['edit']) : null;
    ob_start(); ?>
    <div class="d-flex justify-content-between mb-4"><h1>Utilisateurs</h1></div>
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
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Statut</th><th>Actions</th></tr></thead>
      <tbody><?php foreach($users as $account): ?>
      <tr><td><?= e($account['name']) ?></td><td><?= e($account['email']) ?></td><td><?= e($account['role']) ?></td>
      <td><span class="badge <?= $account['is_active']?'text-bg-success':'text-bg-secondary' ?>"><?= $account['is_active']?'Actif':'Désactivé' ?></span></td>
      <td class="d-flex gap-2"><a class="btn btn-sm btn-primary" href="?action=users&edit=<?= $account['id'] ?>">Modifier</a>
      <form method="post" onsubmit="return confirm('Confirmer cette modification du compte ?')">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle-user">
        <input type="hidden" name="id" value="<?= $account['id'] ?>"><input type="hidden" name="active" value="<?= $account['is_active']?0:1 ?>">
        <button class="btn btn-sm <?= $account['is_active']?'btn-warning':'btn-success' ?>"><?= $account['is_active']?'Désactiver':'Réactiver' ?></button>
      </form></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'categories' && $user['role'] === 'admin') {
    $title = 'Catégories'; $categories = Category::all();
    ob_start(); ?>
    <h1 class="mb-4">Catégories</h1><form method="post" class="card card-body mb-4"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create-category"><input class="form-control mb-2" name="name" placeholder="Nom" required><textarea class="form-control mb-2" name="description" placeholder="Description"></textarea><button class="btn btn-primary">Créer</button></form>
    <div class="list-group"><?php foreach($categories as $category): ?><div class="list-group-item"><form method="post" class="row g-2"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="edit-category"><input type="hidden" name="id" value="<?= $category['id'] ?>"><div class="col-md-3"><input class="form-control" name="name" value="<?= e($category['name']) ?>" required></div><div class="col-md-6"><input class="form-control" name="description" value="<?= e($category['description']) ?>"></div><div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary">Modifier</button></form><form method="post" onsubmit="return confirm('Supprimer cette catégorie ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete-category"><input type="hidden" name="id" value="<?= $category['id'] ?>"><button class="btn btn-sm btn-danger">Supprimer</button></form></div></div><?php endforeach; ?></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'knowledge') {
    $title = 'Base de connaissances';
    $query = trim($_GET['q'] ?? '');
    $articles = Knowledge::search($query);
    ob_start(); ?>
    <h1 class="mb-4">Base de connaissances</h1><form class="mb-4"><input type="hidden" name="action" value="knowledge"><input class="form-control" name="q" value="<?= e($query) ?>" placeholder="Rechercher une solution"></form>
    <?php if($user['role']==='admin'): ?><form method="post" class="card card-body mb-4"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="knowledge-save"><label class="form-label">Titre</label><input class="form-control mb-2" name="title" required><label class="form-label">Contenu</label><textarea class="form-control mb-2" name="content" rows="5" required></textarea><select class="form-select mb-2" name="category_id"><option value="0">Toutes catégories</option><?php foreach(Category::all() as $category): ?><option value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><button class="btn btn-primary">Créer l’article</button></form><?php endif; ?>
    <div class="list-group"><?php foreach($articles as $article): ?><div class="list-group-item"><strong><?= e($article['title']) ?></strong><?php if($article['category_name']): ?> · <small><?= e($article['category_name']) ?></small><?php endif; ?><p class="mt-2 mb-1"><?= nl2br(e($article['content'])) ?></p><?php if($user['role']==='admin'): ?><form method="post" class="mt-2"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="knowledge-toggle"><input type="hidden" name="id" value="<?= $article['id'] ?>"><input type="hidden" name="active" value="<?= $article['is_active']?0:1 ?>"><button class="btn btn-sm <?= $article['is_active']?'btn-warning':'btn-success' ?>"><?= $article['is_active']?'Désactiver':'Activer' ?></button></form><?php endif; ?></div><?php endforeach; ?></div>
    <?php $content = ob_get_clean();
} elseif ($action === 'sla' && $user['role'] === 'admin') {
    $title = 'Paramètres SLA';
    $pdo = \App\Database::connection();
    $rules = $pdo->query('SELECT * FROM sla_settings ORDER BY priority')->fetchAll();
    ob_start(); ?><h1 class="mb-4">Règles SLA</h1><?php foreach($rules as $rule): ?><form method="post" class="card card-body mb-2"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="sla-save"><input type="hidden" name="priority" value="<?= e($rule['priority']) ?>"><strong><?= e($rule['priority']) ?></strong><div class="row g-2 mt-1"><div class="col-md-4"><input class="form-control" type="number" min="1" name="first_response_minutes" value="<?= $rule['first_response_minutes'] ?>"></div><div class="col-md-4"><input class="form-control" type="number" min="1" name="resolution_minutes" value="<?= $rule['resolution_minutes'] ?>"></div><div class="col-md-4"><button class="btn btn-primary w-100">Enregistrer</button></div></div></form><?php endforeach; ?><?php $content = ob_get_clean();
} elseif ($action === 'profile') {
    $title = 'Mon profil'; $account = User::find((int) $user['id']);
    ob_start(); ?>
    <h1 class="mb-4">Informations personnelles</h1><form method="post" class="card card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="profile"><label class="form-label">Nom</label><input class="form-control mb-3" name="name" value="<?= e($account['name']) ?>" required><label class="form-label">Adresse email</label><input class="form-control mb-3" type="email" name="email" value="<?= e($account['email']) ?>" required><label class="form-label">Nouveau mot de passe</label><input class="form-control mb-3" type="password" name="password" minlength="8" placeholder="Laisser vide pour ne pas modifier"><button class="btn btn-primary">Enregistrer</button></form>
    <?php $content = ob_get_clean();
} elseif ($action === 'notifications') {
    $title = 'Notifications'; $notifications = Notification::unread((int) $user['id']);
    ob_start(); ?><div class="d-flex justify-content-between mb-4"><h1>Notifications</h1><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="notifications-read-all"><button class="btn btn-outline-primary">Tout marquer comme lu</button></form></div><div class="list-group"><?php foreach($notifications as $notification): ?><div class="list-group-item d-flex justify-content-between"><div><?php if($notification['ticket_id']): ?><a href="?action=ticket&id=<?= $notification['ticket_id'] ?>"><strong><?= e($notification['message']) ?></strong></a><?php else: ?><strong><?= e($notification['message']) ?></strong><?php endif; ?><small class="d-block text-muted"><?= e($notification['created_at']) ?></small></div><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="notification-read"><input type="hidden" name="id" value="<?= $notification['id'] ?>"><button class="btn btn-sm <?= $notification['is_read']?'btn-light':'btn-primary' ?>"><?= $notification['is_read']?'Lu':'Marquer lu' ?></button></form></div><?php endforeach; ?></div><?php $content = ob_get_clean();
} elseif ($action === 'activity' && $user['role'] === 'admin') {
    $title = 'Journal d’activité'; $activity = Activity::all();
    ob_start(); ?><h1 class="mb-4">Journal d’activité</h1><div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détails</th></tr></thead><tbody><?php foreach($activity as $row): ?><tr><td><?= e($row['created_at']) ?></td><td><?= e($row['name'] ?? 'Système') ?></td><td><?= e($row['action']) ?></td><td><?= e($row['details']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php $content = ob_get_clean();
} elseif ($action === 'performance' && $user['role'] === 'admin') {
    $title = 'Performances'; $pdo = \App\Database::connection();
    $performance = $pdo->query("SELECT u.id,u.name,COUNT(t.id) assigned_count,SUM(t.status='resolu') resolved_count FROM users u LEFT JOIN tickets t ON t.technician_id=u.id AND t.deleted_at IS NULL WHERE u.role='technician' AND u.is_active=1 GROUP BY u.id,u.name ORDER BY u.name")->fetchAll();
    ob_start(); ?><h1 class="mb-4">Performances des techniciens</h1><div class="table-responsive"><table class="table"><thead><tr><th>Technicien</th><th>Tickets attribués</th><th>Résolus</th></tr></thead><tbody><?php foreach($performance as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= $row['assigned_count'] ?></td><td><?= $row['resolved_count'] ?: 0 ?></td></tr><?php endforeach; ?></tbody></table></div><?php $content = ob_get_clean();
} elseif ($action === 'settings' && $user['role'] === 'admin') {
    $title = 'Paramètres'; $pdo = \App\Database::connection(); $settings = $pdo->query('SELECT setting_key,setting_value FROM app_settings')->fetchAll(); $values = []; foreach($settings as $setting){$values[$setting['setting_key']]=$setting['setting_value'];}
    ob_start(); ?><h1 class="mb-4">Paramètres généraux</h1><form method="post" class="card card-body"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="settings"><label class="form-label">Nom de l’application</label><input class="form-control mb-3" name="app_name" value="<?= e($values['app_name'] ?? APP_NAME) ?>"><label class="form-label">Email support</label><input class="form-control mb-3" type="email" name="support_email" value="<?= e($values['support_email'] ?? '') ?>"><label class="form-label">Préfixe des tickets</label><input class="form-control mb-3" name="ticket_prefix" value="<?= e($values['ticket_prefix'] ?? 'HD') ?>"><button class="btn btn-primary">Enregistrer</button></form><?php $content = ob_get_clean();
} elseif ($action === 'ticket') {
    $ticket = Ticket::find((int) ($_GET['id'] ?? 0), $user);
    if (!$ticket) { http_response_code(404); exit('Ticket introuvable.'); }
    $title = 'Ticket #' . $ticket['id'];
    $includeInternal = in_array($user['role'], ['technician','admin'], true);
    $comments = Ticket::comments((int) $ticket['id'], $includeInternal);
    $technicians = User::technicians();
    $attachments = Attachment::forTicket((int) $ticket['id']);
    $pdo = \App\Database::connection();
    $historyStatement = $pdo->prepare('SELECT h.*,u.name FROM ticket_history h JOIN users u ON u.id=h.user_id WHERE h.ticket_id=? ORDER BY h.created_at DESC');
    $historyStatement->execute([(int) $ticket['id']]);
    $history = $historyStatement->fetchAll();
    $rating = Rating::forTicket((int) $ticket['id']);
    $workSession = $user['role']==='technician' ? WorkTime::active((int)$ticket['id'],(int)$user['id']) : null;
    $ticketTime = WorkTime::total((int)$ticket['id']);
    $pdoSla = \App\Database::connection()->prepare('SELECT * FROM sla_settings WHERE priority=?');
    $pdoSla->execute([$ticket['priority']]);
    $sla = $pdoSla->fetch();
    ob_start(); ?>
    <div class="d-flex justify-content-between mb-3"><h1><?= e($ticket['title']) ?></h1><span class="badge text-bg-secondary"><?= e(str_replace('_',' ',$ticket['status'])) ?></span></div>
    <div class="card card-body mb-3"><p><?= nl2br(e($ticket['description'])) ?></p><small>Créé par <?= e($ticket['creator_name']) ?> · <?= e($ticket['priority']) ?> · <?= e($ticket['category_name']) ?></small></div>
    <?php if($sla): ?><div class="alert alert-light border">SLA : première réponse <?= (int)$sla['first_response_minutes'] ?> min · résolution <?= (int)$sla['resolution_minutes'] ?> min · temps enregistré <?= gmdate('H:i:s',$ticketTime) ?></div><?php endif; ?>
    <?php if($user['role']==='employe' && (int)$ticket['user_id']===(int)$user['id'] && $ticket['technician_id']===null): ?>
      <form method="post" class="card card-body mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="edit-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><label class="form-label">Titre</label><input class="form-control mb-2" name="title" value="<?= e($ticket['title']) ?>" required><label class="form-label">Description</label><textarea class="form-control mb-2" name="description" required><?= e($ticket['description']) ?></textarea><div class="row g-2"><select class="form-select col" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option <?= $ticket['priority']===$priority?'selected':'' ?> value="<?= $priority ?>"><?= $priority ?></option><?php endforeach; ?></select><select class="form-select col" name="category_id"><?php foreach(Category::all() as $category): ?><option <?= (int)$ticket['category_id']===(int)$category['id']?'selected':'' ?> value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><button class="btn btn-primary col">Modifier</button></div></form>
      <form method="post" class="mb-3" onsubmit="return confirm('Confirmer l’annulation ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="employee-status"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><input type="hidden" name="status" value="annule"><button class="btn btn-outline-danger">Annuler le ticket</button></form>
    <?php elseif($user['role']==='employe' && $ticket['status']==='resolu'): ?>
      <form method="post" class="mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="employee-status"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><input type="hidden" name="status" value="ouvert"><button class="btn btn-outline-primary">Demander la réouverture</button></form>
    <?php endif; ?>
    <?php if($user['role']==='employe' && $ticket['status']==='resolu'): ?>
      <?php if($rating): ?><div class="alert alert-info">Votre évaluation : <?= (int)$rating['rating'] ?>/5<?php if($rating['comment']): ?> — <?= e($rating['comment']) ?><?php endif; ?></div>
      <?php else: ?><form method="post" class="card card-body mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="rate-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><label class="form-label">Évaluer le technicien</label><select class="form-select mb-2" name="rating" required><?php for($i=1;$i<=5;$i++): ?><option value="<?= $i ?>"><?= $i ?> étoile<?= $i>1?'s':'' ?></option><?php endfor; ?></select><textarea class="form-control mb-2" name="comment" placeholder="Commentaire facultatif"></textarea><button class="btn btn-primary">Valider l’évaluation</button></form><?php endif; ?>
    <?php endif; ?>
    <?php if($user['role']==='technician' && $ticket['technician_id']===null): ?>
      <form method="post" class="mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="take-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><button class="btn btn-success">Prendre en charge</button></form>
    <?php endif; ?>
    <?php if($user['role']==='technician' && (int)$ticket['technician_id']===(int)$user['id']): ?>
      <form method="post" class="d-flex gap-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="work-time"><input type="hidden" name="id" value="<?= $ticket['id'] ?>">
      <?php if(!$workSession): ?><button class="btn btn-outline-success" name="operation" value="start">Démarrer</button>
      <?php elseif($workSession['status']==='running'): ?><button class="btn btn-outline-warning" name="operation" value="pause">Pause</button><button class="btn btn-outline-danger" name="operation" value="finish">Terminer</button>
      <?php else: ?><button class="btn btn-outline-primary" name="operation" value="resume">Reprendre</button><button class="btn btn-outline-danger" name="operation" value="finish">Terminer</button><?php endif; ?>
      </form>
    <?php endif; ?>
    <?php if(in_array($user['role'],['technician','admin'],true) && ($user['role']==='admin' || (int)$ticket['technician_id']===(int)$user['id'])): ?>
      <form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="status"><?php foreach(['ouvert','en_cours','en_attente','resolu','annule'] as $status): ?><option <?= $ticket['status']===$status?'selected':'' ?> value="<?= $status ?>"><?= str_replace('_',' ',e($status)) ?></option><?php endforeach; ?></select></div><button name="action" value="status" class="btn btn-primary col-md-2">Modifier le statut</button></form>
      <form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="priority"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option <?= $ticket['priority']===$priority?'selected':'' ?> value="<?= $priority ?>"><?= $priority ?></option><?php endforeach; ?></select></div><button class="btn btn-outline-primary col-md-2">Priorité</button></form>
      <?php if($user['role']==='technician'): ?><form method="post" class="row g-2 mb-3" onsubmit="return confirm('Libérer ce ticket ?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="release-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><button class="btn btn-outline-warning">Libérer</button></form><form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="transfer-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="technician_id"><?php foreach($technicians as $tech): ?><?php if((int)$tech['id']!=(int)$user['id']): ?><option value="<?= $tech['id'] ?>"><?= e($tech['name']) ?></option><?php endif; ?><?php endforeach; ?></select></div><button class="btn btn-outline-secondary col-md-2">Transférer</button></form><?php endif; ?>
    <?php endif; ?>
    <?php if($user['role']==='admin'): ?>
      <form method="post" class="card card-body mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="admin-edit-ticket"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><label class="form-label">Titre</label><input class="form-control mb-2" name="title" value="<?= e($ticket['title']) ?>" required><label class="form-label">Description</label><textarea class="form-control mb-2" name="description" required><?= e($ticket['description']) ?></textarea><div class="row g-2"><select class="form-select col" name="priority"><?php foreach(['faible','normale','élevée','urgente'] as $priority): ?><option <?= $ticket['priority']===$priority?'selected':'' ?> value="<?= $priority ?>"><?= $priority ?></option><?php endforeach; ?></select><select class="form-select col" name="category_id"><?php foreach(Category::all() as $category): ?><option <?= (int)$ticket['category_id']===(int)$category['id']?'selected':'' ?> value="<?= $category['id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select><button class="btn btn-primary col">Modifier le ticket</button></div></form>
      <form method="post" class="row g-2 mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="assign"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><div class="col-md-4"><select class="form-select" name="technician_id"><option value="0">Non attribué</option><?php foreach($technicians as $tech): ?><option <?= (int)$ticket['technician_id']===(int)$tech['id']?'selected':'' ?> value="<?= $tech['id'] ?>"><?= e($tech['name']) ?></option><?php endforeach; ?></select></div><button class="btn btn-outline-primary col-md-2">Affecter</button></form>
    <?php endif; ?>
    <h2 class="h4">Commentaires</h2><?php foreach($comments as $comment): ?><div class="border rounded p-2 mb-2"><strong><?= e($comment['name']) ?></strong><?php if(!empty($comment['is_internal'])): ?><span class="badge text-bg-dark ms-2">Note interne</span><?php endif; ?><small class="text-muted"> · <?= e($comment['created_at']) ?></small><div><?= nl2br(e($comment['content'])) ?></div></div><?php endforeach; ?>
    <form method="post" class="mt-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="comment"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><textarea class="form-control mb-2" name="content" required placeholder="Ajouter un commentaire"></textarea><?php if(in_array($user['role'],['technician','admin'],true)): ?><select class="form-select mb-2" name="kind"><option value="public">Commentaire visible par l’employé</option><?php if($user['role']==='technician'): ?><option value="internal">Note interne</option><?php endif; ?></select><?php endif; ?><button class="btn btn-secondary">Envoyer</button></form>
    <h2 class="h4 mt-4">Pièces jointes</h2><form method="post" enctype="multipart/form-data" class="mb-3"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="upload"><input type="hidden" name="id" value="<?= $ticket['id'] ?>"><input class="form-control mb-2" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,.txt" required><button class="btn btn-outline-secondary">Ajouter</button></form><ul class="list-group mb-3"><?php foreach($attachments as $attachment): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($attachment['original_name']) ?></span><a href="?action=download&id=<?= $attachment['id'] ?>">Télécharger</a></li><?php endforeach; ?></ul>
    <h2 class="h4 mt-4">Historique</h2><div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Ancien statut</th><th>Nouveau statut</th></tr></thead><tbody><?php foreach($history as $row): ?><tr><td><?= e($row['created_at']) ?></td><td><?= e($row['name']) ?></td><td><?= e($row['action']) ?></td><td><?= e($row['old_status']) ?></td><td><?= e($row['new_status']) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php $content = ob_get_clean();
} else {
    $title = 'Page introuvable'; $content = '<h1>Page introuvable</h1>';
}
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($title) ?> - <?= APP_NAME ?></title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/css/app.css" rel="stylesheet"></head><body>
<?php if($user): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary"><div class="container"><a class="navbar-brand" href="?action=dashboard">HelpDesk Pro</a><button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"><span class="navbar-toggler-icon"></span></button><div class="collapse navbar-collapse" id="mainNav"><div class="ms-auto d-flex flex-wrap align-items-center gap-2 py-2 py-lg-0">
<?php if($user['role']==='admin'): ?><a class="text-white" href="?action=users">Utilisateurs</a><a class="text-white" href="?action=categories">Catégories</a><a class="text-white" href="?action=activity">Activités</a><a class="text-white" href="?action=performance">Performances</a><a class="text-white" href="?action=settings">Paramètres</a><a class="text-white" href="?action=sla">SLA</a><a class="text-white" href="?action=export&type=tickets">CSV tickets</a><a class="text-white" href="?action=export&type=users">CSV utilisateurs</a><a class="text-white" href="?action=export&type=ratings">CSV évaluations</a><?php endif; ?>
<a class="text-white" href="?action=knowledge">FAQ</a>
<a class="text-white" href="?action=notifications">Notifications<?php $count=Notification::unreadCount((int)$user['id']); if($count): ?> <span class="badge text-bg-light text-primary"><?= $count ?></span><?php endif; ?></a><a class="text-white" href="?action=profile">Profil</a><span class="text-white"><?= e($user['name']) ?> · <a class="text-white" href="?action=logout">Déconnexion</a></span></div></div></div></nav>
<?php endif; ?>
<main class="container py-4"><?php if(!empty($_SESSION['flash'])): ?><div class="alert alert-<?= e($_SESSION['flash']['type']) ?>"><?= e($_SESSION['flash']['message']) ?></div><?php unset($_SESSION['flash']); endif; ?><?= $content ?></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
