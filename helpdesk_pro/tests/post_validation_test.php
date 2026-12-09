<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$cases = [
    [
        'name' => 'requête de connexion valide',
        'action' => 'login',
        'post' => ['action' => 'login', 'csrf' => 'token', 'email' => 'user@example.test', 'password' => 'secret'],
        'expected' => true,
    ],
    [
        'name' => 'action de connexion absente',
        'action' => 'login',
        'post' => ['csrf' => 'token', 'email' => 'user@example.test', 'password' => 'secret'],
        'expected' => false,
    ],
    [
        'name' => 'action POST différente de la route validée',
        'action' => 'login',
        'post' => ['action' => 'profile', 'csrf' => 'token', 'email' => 'user@example.test', 'password' => 'secret'],
        'expected' => false,
    ],
    [
        'name' => 'champ obligatoire absent',
        'action' => 'login',
        'post' => ['action' => 'login', 'csrf' => 'token', 'email' => 'user@example.test'],
        'expected' => false,
    ],
    [
        'name' => 'valeur scalaire envoyée comme tableau',
        'action' => 'create-ticket',
        'post' => ['action' => 'create-ticket', 'csrf' => 'token', 'title' => 'Test', 'description' => 'Test', 'priority' => ['urgente'], 'category_id' => '1'],
        'expected' => false,
    ],
    [
        'name' => 'priorité non autorisée',
        'action' => 'create-ticket',
        'post' => ['action' => 'create-ticket', 'csrf' => 'token', 'title' => 'Test', 'description' => 'Test', 'priority' => 'critique', 'category_id' => '1'],
        'expected' => false,
    ],
    [
        'name' => 'priorité fournie par le navigateur reste un champ valide ignoré côté serveur',
        'action' => 'create-ticket',
        'post' => ['action' => 'create-ticket', 'csrf' => 'token', 'title' => 'Test', 'description' => 'Test', 'priority' => 'urgente', 'category_id' => '1', 'equipment_type' => 'none'],
        'expected' => true,
    ],
    [
        'name' => 'changement de mot de passe valide',
        'action' => 'profile-password',
        'post' => ['action' => 'profile-password', 'csrf' => 'token', 'current_password' => 'ancien-secret', 'new_password' => 'nouveau-secret', 'confirm_password' => 'nouveau-secret'],
        'expected' => true,
    ],
    [
        'name' => 'confirmation du nouveau mot de passe obligatoire',
        'action' => 'profile-password',
        'post' => ['action' => 'profile-password', 'csrf' => 'token', 'current_password' => 'ancien-secret', 'new_password' => 'nouveau-secret'],
        'expected' => false,
    ],
    [
        'name' => 'identifiant non entier',
        'action' => 'assign',
        'post' => ['action' => 'assign', 'csrf' => 'token', 'id' => '1.5', 'technician_id' => '2'],
        'expected' => false,
    ],
    [
        'name' => 'suppression de ticket avec identifiant valide',
        'action' => 'delete-ticket',
        'post' => ['action' => 'delete-ticket', 'csrf' => 'token', 'id' => '3'],
        'expected' => true,
    ],
    [
        'name' => 'suppression définitive de ticket avec identifiant valide',
        'action' => 'permanently-delete-ticket',
        'post' => ['action' => 'permanently-delete-ticket', 'csrf' => 'token', 'id' => '3'],
        'expected' => true,
    ],
    [
        'name' => 'suppression définitive de ticket sans jeton CSRF',
        'action' => 'permanently-delete-ticket',
        'post' => ['action' => 'permanently-delete-ticket', 'id' => '3'],
        'expected' => false,
    ],
    [
        'name' => 'suppression définitive de compte avec identifiant valide',
        'action' => 'delete-user',
        'post' => ['action' => 'delete-user', 'csrf' => 'token', 'id' => '3'],
        'expected' => true,
    ],
    [
        'name' => 'suppression définitive de compte sans jeton CSRF',
        'action' => 'delete-user',
        'post' => ['action' => 'delete-user', 'id' => '3'],
        'expected' => false,
    ],
    [
        'name' => 'identifiant invalide pour la suppression définitive du compte',
        'action' => 'delete-user',
        'post' => ['action' => 'delete-user', 'csrf' => 'token', 'id' => '3.5'],
        'expected' => false,
    ],
    [
        'name' => 'suppression sans jeton CSRF',
        'action' => 'delete-ticket',
        'post' => ['action' => 'delete-ticket', 'id' => '3'],
        'expected' => false,
    ],
    [
        'name' => 'identifiant hors plage SQL',
        'action' => 'delete-ticket',
        'post' => ['action' => 'delete-ticket', 'csrf' => 'token', 'id' => '4294967296'],
        'expected' => false,
    ],
    [
        'name' => 'identifiant de ticket nul',
        'action' => 'delete-ticket',
        'post' => ['action' => 'delete-ticket', 'csrf' => 'token', 'id' => '0'],
        'expected' => false,
    ],
    [
        'name' => 'valeur enum vide et présente',
        'action' => 'comment',
        'post' => ['action' => 'comment', 'csrf' => 'token', 'id' => '1', 'content' => 'Commentaire', 'kind' => ''],
        'expected' => false,
    ],
    [
        'name' => 'champ optionnel vide',
        'action' => 'phone-call-create',
        'post' => [
            'csrf' => 'token',
            'action' => 'phone-call-create',
            'caller_name' => 'Appelant',
            'phone_number' => '',
            'direction' => 'entrant',
            'called_at' => '2026-11-27T12:00',
            'duration_minutes' => '',
            'reason' => 'Assistance',
            'summary' => 'Résumé',
            'outcome' => 'Suivi prévu',
            'ticket_id' => '',
        ],
        'expected' => true,
    ],
    [
        'name' => 'compte rendu d’intervention sans durée de travail',
        'action' => 'intervention-save',
        'post' => [
            'action' => 'intervention-save',
            'csrf' => 'token',
            'id' => '1',
            'occurred_at' => '2026-11-27T12:00',
            'description' => 'Travail effectué',
            'diagnosis' => 'Diagnostic',
            'solution' => 'Solution',
            'result' => 'Résultat',
        ],
        'expected' => true,
    ],
    [
        'name' => 'modification d’un compte rendu avec ses identifiants et champs obligatoires',
        'action' => 'intervention-update',
        'post' => [
            'action' => 'intervention-update',
            'csrf' => 'token',
            'id' => '3',
            'ticket_id' => '8',
            'occurred_at' => '2026-11-27T12:00',
            'description' => 'Travail effectué',
            'diagnosis' => 'Diagnostic',
            'solution' => 'Solution',
            'result' => 'Résultat',
        ],
        'expected' => true,
    ],
    [
        'name' => 'action POST inconnue',
        'action' => 'action-inconnue',
        'post' => ['action' => 'action-inconnue', 'csrf' => 'token'],
        'expected' => false,
    ],
    [
        'name' => 'email facultatif vide',
        'action' => 'settings',
        'post' => ['action' => 'settings', 'csrf' => 'token', 'app_name' => 'HelpDesk', 'support_email' => '', 'ticket_prefix' => 'HD'],
        'expected' => true,
    ],
    [
        'name' => 'formulaire de création d’équipement valide',
        'action' => 'asset-create',
        'post' => [
            'action' => 'asset-create',
            'csrf' => 'token',
            'name' => 'Ordinateur portable',
            'category' => 'ordinateur_portable',
            'brand' => '',
            'model' => '',
            'serial_number' => '',
            'inventory_number' => '',
            'purchased_on' => '',
            'purchase_price' => '',
            'warranty_until' => '',
            'status' => 'available',
            'location' => '',
            'assigned_user_id' => '',
            'description' => '',
        ],
        'expected' => true,
    ],
    [
        'name' => 'catégorie d’équipement non autorisée',
        'action' => 'asset-create',
        'post' => [
            'action' => 'asset-create',
            'csrf' => 'token',
            'name' => 'Équipement',
            'category' => 'autre_chose',
            'brand' => '',
            'model' => '',
            'serial_number' => '',
            'inventory_number' => '',
            'purchased_on' => '',
            'purchase_price' => '',
            'warranty_until' => '',
            'status' => 'available',
            'location' => '',
            'assigned_user_id' => '',
            'description' => '',
        ],
        'expected' => false,
    ],
];

foreach ($cases as $case) {
    $_POST = $case['post'];
    $valid = valid_post_payload($case['action']);
    if ($valid !== $case['expected']) {
        fwrite(STDERR, 'ÉCHEC - ' . $case['name'] . PHP_EOL);
        exit(1);
    }
    echo 'OK - ' . $case['name'] . PHP_EOL;
}

$loginForm = file_get_contents(__DIR__ . '/../public/index.php');
if (!str_contains($loginForm, '<input type="hidden" name="action" value="login">')) {
    fwrite(STDERR, 'ÉCHEC - le formulaire de connexion transmet action=login' . PHP_EOL);
    exit(1);
}
echo 'OK - le formulaire de connexion transmet action=login' . PHP_EOL;

$_SESSION['csrf'] = 'valid-test-token';
$_POST['csrf'] = 'valid-test-token';
verify_csrf();
echo 'OK - un jeton CSRF valide est toujours accepté' . PHP_EOL;

$employeeForm = file_get_contents(__DIR__ . '/../public/index.php');
if (
    !str_contains($employeeForm, "'priority' => 'normale'")
    || !str_contains($employeeForm, 'name="action" value="profile-password"')
    || !str_contains($employeeForm, 'name="current_password"')
    || !str_contains($employeeForm, 'name="new_password"')
) {
    fwrite(STDERR, 'ÉCHEC - les protections de création et de profil employé sont présentes' . PHP_EOL);
    exit(1);
}
echo 'OK - la création impose la priorité normale et le profil ne propose que le changement de mot de passe' . PHP_EOL;
