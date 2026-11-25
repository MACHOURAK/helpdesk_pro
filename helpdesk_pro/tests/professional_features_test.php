<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\Activity;
use App\Models\Attachment;
use App\Models\Notification;
use App\Models\Ticket;
use App\Models\User;

$pdo = Database::connection();

$tables = ['attachments','notifications','activity_log','app_settings'];
foreach ($tables as $table) {
    $exists = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    $exists->execute([DB_NAME,$table]);
    echo strtoupper($table) . '=' . ((int) $exists->fetchColumn() ? 'YES' : 'NO') . PHP_EOL;
}

$commentColumn = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME="comments" AND COLUMN_NAME="is_internal"');
$commentColumn->execute([DB_NAME]);
echo 'COMMENTS_INTERNAL=' . ((int) $commentColumn->fetchColumn() ? 'YES' : 'NO') . PHP_EOL;

$users = [];
foreach (['admin@helpdesk.local','tech@helpdesk.local','amine@helpdesk.local','employee@helpdesk.local'] as $email) {
    $statement = $pdo->prepare('SELECT id,name,email,role,is_active FROM users WHERE email=?');
    $statement->execute([$email]);
    $users[$email] = $statement->fetch();
}

echo 'EMPLOYEE_OWN_TICKET=' . (Ticket::find(3, $users['employee@helpdesk.local']) ? 'VISIBLE' : 'HIDDEN') . PHP_EOL;
echo 'EMPLOYEE_OTHER_TICKET=' . (Ticket::find(4, $users['employee@helpdesk.local']) ? 'UNEXPECTED' : 'BLOCKED') . PHP_EOL;
echo 'TECH_DEMO_OTHER_TICKET=' . (Ticket::find(4, $users['tech@helpdesk.local']) ? 'UNEXPECTED_AVAILABLE' : 'HIDDEN_ASSIGNED') . PHP_EOL;
echo 'TECH_AMINE_ASSIGNED_TICKET=' . (Ticket::find(2, $users['amine@helpdesk.local']) ? 'VISIBLE' : 'HIDDEN') . PHP_EOL;
echo 'TECH_AMINE_OTHER_ASSIGNED=' . (Ticket::find(1, $users['amine@helpdesk.local']) ? 'UNEXPECTED' : 'BLOCKED') . PHP_EOL;
echo 'ADMIN_ALL=' . (Ticket::find(6, $users['admin@helpdesk.local']) ? 'VISIBLE' : 'HIDDEN') . PHP_EOL;

$employeeId = (int) $users['employee@helpdesk.local']['id'];
$insert = $pdo->prepare('INSERT INTO comments (ticket_id,user_id,content,is_internal) VALUES (?,?,?,1)');
$insert->execute([1,$employeeId,'TEST_NOTE_INTERNE_A_SUPPRIMER']);
$testCommentId = (int) $pdo->lastInsertId();
$employeeComments = Ticket::comments(1, false);
$internalVisibleToEmployee = false;
foreach ($employeeComments as $comment) {
    if ((int) $comment['id'] === $testCommentId) $internalVisibleToEmployee = true;
}
echo 'INTERNAL_HIDDEN_FROM_EMPLOYEE=' . (!$internalVisibleToEmployee ? 'YES' : 'NO') . PHP_EOL;
$delete = $pdo->prepare('DELETE FROM comments WHERE id=?');
$delete->execute([$testCommentId]);

Notification::add($employeeId, 3, 'test', 'Test de notification');
$notification = $pdo->query("SELECT id FROM notifications WHERE user_id=$employeeId AND type='test' ORDER BY id DESC LIMIT 1")->fetch();
if ($notification) {
    Notification::markRead((int) $notification['id'], $employeeId);
    $deleteNotification = $pdo->prepare("DELETE FROM notifications WHERE id=?");
    $deleteNotification->execute([(int) $notification['id']]);
}
echo 'NOTIFICATION_CREATE_READ=' . ($notification ? 'YES' : 'NO') . PHP_EOL;

Activity::add((int) $users['admin@helpdesk.local']['id'], 'TEST', 'Test du journal');
$activityId = (int) $pdo->query("SELECT id FROM activity_log WHERE action='TEST' ORDER BY id DESC LIMIT 1")->fetchColumn();
$deleteActivity = $pdo->prepare('DELETE FROM activity_log WHERE id=?');
$deleteActivity->execute([$activityId]);
echo 'ACTIVITY_LOG=' . ($activityId ? 'YES' : 'NO') . PHP_EOL;

$profileUnique = User::updatePersonalProfile($employeeId, 'Employé Démo', 'admin@helpdesk.local');
echo 'PROFILE_DUPLICATE_EMAIL_BLOCK=' . (!$profileUnique ? 'YES' : 'NO') . PHP_EOL;

$ticket3 = $pdo->query('SELECT technician_id,status FROM tickets WHERE id=3')->fetch();
echo 'EMPLOYEE_EDIT_AVAILABLE=' . ($ticket3['technician_id'] === null && $ticket3['status'] !== 'annule' ? 'ALLOWED' : 'BLOCKED') . PHP_EOL;

$attachmentsCount = (int) $pdo->query('SELECT COUNT(*) FROM attachments')->fetchColumn();
echo 'ATTACHMENTS_TABLE_READY=' . ($attachmentsCount >= 0 ? 'YES' : 'NO') . PHP_EOL;
