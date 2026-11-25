<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\Knowledge;
use App\Models\Notification;
use App\Models\Rating;
use App\Models\WorkTime;

$pdo = Database::connection();
$pdo->beginTransaction();

$admin = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1 LIMIT 1")->fetch();
$tech = $pdo->query("SELECT id FROM users WHERE role='technician' AND is_active=1 LIMIT 1")->fetch();
$employee = $pdo->query("SELECT id FROM users WHERE role='employe' AND is_active=1 LIMIT 1")->fetch();
$ticket = $pdo->query("SELECT id,status,technician_id,user_id FROM tickets WHERE deleted_at IS NULL LIMIT 1")->fetch();

$adminCount = Notification::notifyUsers('admin',(int)$ticket['id'],'test_admin','Test transactionnel');
$techCount = Notification::notifyAllAvailableTechnicians((int)$ticket['id'],'Test transactionnel');
echo 'NOTIFY_ADMIN=' . $adminCount . PHP_EOL;
echo 'NOTIFY_TECH=' . $techCount . PHP_EOL;

$ratingOk = Rating::add((int)$ticket['id'],(int)$employee['id'],(int)($ticket['technician_id'] ?? $tech['id']),5,'Test transactionnel');
echo 'RATING_ADD=' . ($ratingOk ? 'YES' : 'NO') . PHP_EOL;

$workTicketId = (int)$ticket['id'];
$workTechnicianId = (int)($ticket['technician_id'] ?? $tech['id']);
$workStarted = WorkTime::start($workTicketId,$workTechnicianId);
$workFinished = $workStarted ? WorkTime::finish($workTicketId,$workTechnicianId) : false;
echo 'WORK_START_FINISH=' . ($workStarted && $workFinished ? 'YES' : 'NO') . PHP_EOL;

Knowledge::create((int)$admin['id'],null,'Test FAQ transactionnel','Contenu transactionnel');
$faq = $pdo->query("SELECT id FROM knowledge_articles WHERE title='Test FAQ transactionnel'")->fetch();
echo 'KNOWLEDGE_CREATE=' . ($faq ? 'YES' : 'NO') . PHP_EOL;

$pdo->rollBack();

$sla = $pdo->query("SELECT COUNT(*) FROM sla_settings")->fetchColumn();
echo 'SLA_RULES=' . $sla . PHP_EOL;

$ratingTable = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ticket_ratings'")->fetchColumn();
$workTable = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ticket_work_sessions'")->fetchColumn();
$faqTable = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='knowledge_articles'")->fetchColumn();
echo 'PHASE2_TABLES=' . implode(',',[$ratingTable,$workTable,$faqTable]) . PHP_EOL;
