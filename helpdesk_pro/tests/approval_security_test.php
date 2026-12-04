<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Models\SecurityEvent;

function assertCase(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'ÉCHEC - ' . $message . PHP_EOL);
        exit(1);
    }
    echo 'OK - ' . $message . PHP_EOL;
}

$validApproval = [
    'action' => 'approval-create',
    'csrf' => 'test-token',
    'title' => 'Ordinateur de remplacement',
    'description' => 'Le poste actuel ne démarre plus.',
    'priority' => 'normale',
    'category_id' => '1',
];
$_POST = $validApproval;
assertCase(valid_post_payload('approval-create'), 'demande d’approbation valide');

$_POST = $validApproval;
$_POST['priority'] = 'critique';
assertCase(!valid_post_payload('approval-create'), 'priorité d’approbation non autorisée rejetée');

$_POST = $validApproval;
$_POST['title'] = str_repeat('x', 181);
assertCase(!valid_post_payload('approval-create'), 'titre au-delà de la limite rejeté');

$_POST = ['action' => 'approval-reject', 'csrf' => 'test-token', 'id' => '7', 'comment' => ''];
assertCase(!valid_post_payload('approval-reject'), 'commentaire de rejet obligatoire');

$_POST = ['action' => 'approval-reject', 'csrf' => 'test-token', 'id' => '7', 'comment' => 'Demande incomplète.'];
assertCase(valid_post_payload('approval-reject'), 'rejet avec commentaire valide');
$_POST = ['action' => 'approval-reject', 'csrf' => 'test-token', 'id' => '7', 'comment' => str_repeat('x', 5001)];
assertCase(!valid_post_payload('approval-reject'), 'commentaire de rejet trop long rejeté');

$_POST = ['action' => 'approval-cancel', 'csrf' => 'test-token', 'id' => '7'];
assertCase(valid_post_payload('approval-cancel'), 'annulation avec identifiant valide');

$_POST = ['action' => 'approval-create-ticket', 'csrf' => 'test-token', 'id' => '7'];
assertCase(valid_post_payload('approval-create-ticket'), 'création du ticket lié réservée à un POST valide');

$_POST = ['action' => 'logout', 'csrf' => 'test-token'];
assertCase(valid_post_payload('logout'), 'déconnexion POST avec jeton CSRF');
$_POST = ['action' => 'logout'];
assertCase(!valid_post_payload('logout'), 'déconnexion sans jeton CSRF rejetée');

assertCase(SecurityEvent::validatedIpAddress('192.0.2.10') === '192.0.2.10', 'adresse IPv4 valide conservée');
assertCase(SecurityEvent::validatedIpAddress('2001:db8::1') === '2001:db8::1', 'adresse IPv6 valide conservée');
assertCase(SecurityEvent::validatedIpAddress('not-an-ip') === null, 'adresse IP invalide exclue des événements');
assertCase(SecurityEvent::validatedIpAddress(null) === null, 'adresse distante absente enregistrée comme nulle');

$migration = file_get_contents(__DIR__ . '/../database/migration_approvals_security.sql');
assertCase(
    is_string($migration)
        && str_contains($migration, 'CREATE TABLE IF NOT EXISTS approval_requests')
        && str_contains($migration, 'CREATE TABLE IF NOT EXISTS approval_request_history')
        && str_contains($migration, 'CREATE TABLE IF NOT EXISTS security_events')
        && str_contains($migration, "'ticket_created'")
        && str_contains($migration, 'ADD COLUMN approval_request_id INT UNSIGNED NULL'),
    'migration additive contient les tables et la colonne nullable attendues'
);
$approvalModel = file_get_contents(__DIR__ . '/../app/Models/ApprovalRequest.php');
assertCase(
    is_string($approvalModel)
        && str_contains($approvalModel, "status='pending' FOR UPDATE")
        && str_contains($approvalModel, "status='approved' AND ticket_id IS NULL FOR UPDATE")
        && str_contains($approvalModel, 'ticket_id IS NULL'),
    'décision verrouillée et création séparée du ticket limitée à une approbation sans ticket'
);
$securityModel = file_get_contents(__DIR__ . '/../app/Models/SecurityEvent.php');
assertCase(
    is_string($securityModel)
        && str_contains($securityModel, 'INSERT INTO security_events (user_id,event_type,severity,ip_address)')
        && !str_contains($securityModel, 'password')
        && !str_contains($securityModel, 'email')
        && !str_contains($securityModel, 'token')
        && !str_contains($securityModel, 'cookie'),
    'journal de sécurité limité aux champs autorisés'
);

echo 'Tous les tests approbation/sécurité sont passés.' . PHP_EOL;
