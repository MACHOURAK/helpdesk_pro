<?php
declare(strict_types=1);

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/Database.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Jeton de sécurité invalide.');
    }
}

function redirect(string $url): never
{
    header('Location: ' . BASE_URL . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = compact('type', 'message');
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function valid_date(string $value): bool
{
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = \DateTimeImmutable::getLastErrors();
    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function valid_post_payload(string $action): bool
{
    $schemas = [
        'login' => ['email' => 'email', 'password' => 'required'],
        'logout' => [],
        'approval-create' => [
            'title' => 'required',
            'description' => 'required',
            'priority' => 'enum:faible,normale,élevée,urgente',
            'category_id' => 'int',
            'additional_details' => 'optional',
        ],
        'approval-cancel' => ['id' => 'int'],
        'approval-approve' => ['id' => 'int'],
        'approval-reject' => ['id' => 'int', 'comment' => 'required'],
        'approval-create-ticket' => ['id' => 'int'],
        'create-ticket' => [
            'title' => 'required',
            'description' => 'required',
            'category_id' => 'int',
            'priority' => 'optional_enum:faible,normale,élevée,urgente',
            'equipment_type' => 'enum:none,ordinateur_fixe,ordinateur_portable,ecran,imprimante,telephone,serveur,equipement_reseau,peripherique,autre',
            'additional_details' => 'optional',
        ],
        'status' => ['id' => 'int', 'status' => 'enum:ouvert,en_cours,en_attente,resolu,annule'],
        'intervention-save' => ['id' => 'int', 'occurred_at' => 'required', 'description' => 'required', 'diagnosis' => 'required', 'solution' => 'required', 'result' => 'required'],
        'intervention-update' => ['id' => 'int', 'ticket_id' => 'int', 'occurred_at' => 'required', 'description' => 'required', 'diagnosis' => 'required', 'solution' => 'required', 'result' => 'required'],
        'phone-call-create' => ['caller_name' => 'required', 'phone_number' => 'optional', 'direction' => 'enum:entrant,sortant', 'called_at' => 'required', 'duration_minutes' => 'optional_int0', 'reason' => 'required', 'summary' => 'required', 'outcome' => 'required', 'ticket_id' => 'optional_int'],
        'assign' => ['id' => 'int', 'technician_id' => 'int0'],
        'take-ticket' => ['id' => 'int'],
        'comment' => ['id' => 'int', 'content' => 'required', 'kind' => 'optional_enum:public,internal'],
        'edit-ticket' => ['id' => 'int', 'title' => 'required', 'description' => 'required', 'priority' => 'enum:faible,normale,élevée,urgente', 'category_id' => 'int'],
        'employee-status' => ['id' => 'int', 'status' => 'enum:annule,ouvert'],
        'release-ticket' => ['id' => 'int'],
        'transfer-ticket' => ['id' => 'int', 'technician_id' => 'int', 'reason' => 'optional'],
        'asset-report' => ['id' => 'int', 'description' => 'required'],
        'message-send' => ['recipient_id' => 'int', 'body' => 'required'],
        'priority' => ['id' => 'int', 'priority' => 'enum:faible,normale,élevée,urgente'],
        'upload' => ['id' => 'int'],
        'notification-read' => ['id' => 'int'],
        'notifications-read-all' => [],
        'rate-ticket' => ['id' => 'int', 'rating' => 'int_1_5', 'comment' => 'optional'],
        'knowledge-save' => ['title' => 'required', 'content' => 'required', 'category_id' => 'optional_int0', 'id' => 'optional_int0'],
        'knowledge-toggle' => ['id' => 'int', 'active' => 'enum:0,1'],
        'profile' => ['name' => 'required', 'email' => 'email', 'password' => 'optional'],
        'profile-password' => ['current_password' => 'required', 'new_password' => 'required', 'confirm_password' => 'required'],
        'create-user' => ['name' => 'required', 'email' => 'email', 'password' => 'required', 'role' => 'enum:employe,technician,admin'],
        'update-user' => ['id' => 'int', 'name' => 'required', 'email' => 'email', 'role' => 'enum:employe,technician,admin'],
        'toggle-user' => ['id' => 'int', 'active' => 'enum:0,1'],
        'create-category' => ['name' => 'required', 'description' => 'optional'],
        'edit-category' => ['id' => 'int', 'name' => 'required', 'description' => 'optional'],
        'delete-category' => ['id' => 'int'],
        'admin-edit-ticket' => ['id' => 'int', 'title' => 'required', 'description' => 'required', 'priority' => 'enum:faible,normale,élevée,urgente', 'category_id' => 'int'],
        'delete-ticket' => ['id' => 'int'],
        'restore-ticket' => ['id' => 'int'],
        'settings' => ['app_name' => 'string', 'support_email' => 'optional_email', 'ticket_prefix' => 'string'],
        'sla-save' => ['priority' => 'enum:faible,normale,élevée,urgente', 'first_response_minutes' => 'int', 'resolution_minutes' => 'int'],
        'asset-create' => [
            'name' => 'required',
            'category' => 'enum:ordinateur_fixe,ordinateur_portable,ecran,imprimante,telephone,serveur,equipement_reseau,peripherique,autre',
            'brand' => 'optional',
            'model' => 'optional',
            'serial_number' => 'optional',
            'inventory_number' => 'optional',
            'purchased_on' => 'optional',
            'purchase_price' => 'optional',
            'warranty_until' => 'optional',
            'status' => 'enum:available,assigned,repair,out_of_service,archived',
            'location' => 'optional',
            'assigned_user_id' => 'optional_int0',
            'description' => 'optional',
        ],
        'asset-update' => [
            'id' => 'int',
            'name' => 'required',
            'category' => 'enum:ordinateur_fixe,ordinateur_portable,ecran,imprimante,telephone,serveur,equipement_reseau,peripherique,autre',
            'brand' => 'optional',
            'model' => 'optional',
            'serial_number' => 'optional',
            'inventory_number' => 'optional',
            'purchased_on' => 'optional',
            'purchase_price' => 'optional',
            'warranty_until' => 'optional',
            'status' => 'enum:available,assigned,repair,out_of_service,archived',
            'location' => 'optional',
            'assigned_user_id' => 'optional_int0',
            'description' => 'optional',
        ],
        'asset-archive' => ['id' => 'int'],
        'asset-ticket-link' => ['asset_id' => 'int', 'ticket_id' => 'int'],
    ];

    if (
        !array_key_exists($action, $schemas)
        || !isset($_POST['action'])
        || !is_string($_POST['action'])
        || $_POST['action'] !== $action
        || !isset($_POST['csrf'])
        || !is_string($_POST['csrf'])
        || $_POST['csrf'] === ''
    ) {
        return false;
    }

    foreach ($schemas[$action] as $field => $rule) {
        $optional = str_starts_with($rule, 'optional');
        if (!array_key_exists($field, $_POST)) {
            if ($optional) {
                continue;
            }
            return false;
        }

        $value = $_POST[$field];
        if (!is_string($value)) {
            return false;
        }

        if ($optional && $value === '') {
            if (in_array($rule, ['optional', 'optional_email', 'optional_int', 'optional_int0'], true)) {
                continue;
            }
            return false;
        }

        if (str_starts_with($rule, 'enum:') || str_starts_with($rule, 'optional_enum:')) {
            $values = explode(',', substr($rule, strpos($rule, ':') + 1));
            if (!in_array($value, $values, true)) {
                return false;
            }
        } elseif ($rule === 'email' || $rule === 'optional_email') {
            if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return false;
            }
        } elseif (in_array($rule, ['int', 'int0', 'optional_int', 'optional_int0', 'int_1_5'], true)) {
            $number = filter_var($value, FILTER_VALIDATE_INT);
            $minimum = in_array($rule, ['int0', 'optional_int0'], true) ? 0 : 1;
            $maximum = $rule === 'int_1_5' ? 5 : null;
            if (
                $number === false
                || $number < $minimum
                || ($maximum !== null && $number > $maximum)
                || ($rule !== 'int_1_5' && $number > 4294967295)
            ) {
                return false;
            }
        } elseif (in_array($rule, ['required', 'string'], true) && $rule === 'required' && trim($value) === '') {
            return false;
        }
    }

    $maxLengths = [
        'approval-reject' => ['comment' => 5000],
        'create-ticket' => ['title' => 180, 'description' => 8000, 'priority' => 20, 'additional_details' => 5000],
        'approval-create' => ['title' => 180, 'description' => 10000, 'priority' => 20, 'additional_details' => 5000],
        'transfer-ticket' => ['reason' => 500],
        'asset-report' => ['description' => 4500],
        'message-send' => ['body' => 5000],
        'profile-password' => ['current_password' => 255, 'new_password' => 255, 'confirm_password' => 255],
    ];
    foreach ($maxLengths[$action] ?? [] as $field => $maxLength) {
        if (isset($_POST[$field]) && strlen($_POST[$field]) > $maxLength) {
            return false;
        }
    }

    return true;
}
