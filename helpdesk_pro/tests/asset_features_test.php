<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\Asset;

$pdo = Database::connection();
if (!Asset::isInstalled()) {
    fwrite(STDERR, "Migration requise : database/migration_asset_management.sql\n");
    exit(2);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'OK - ' . $message . PHP_EOL;
};

$pdo->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(6));
    $insertUser = $pdo->prepare(
        'INSERT INTO users (name,email,password,role,is_active) VALUES (?,?,?,?,1)'
    );
    $insertUser->execute(['Asset admin ' . $suffix, 'asset-admin-' . $suffix . '@helpdesk-test.local', password_hash($suffix, PASSWORD_DEFAULT), 'admin']);
    $adminId = (int) $pdo->lastInsertId();
    $insertUser->execute(['Asset employee ' . $suffix, 'asset-employee-' . $suffix . '@helpdesk-test.local', password_hash($suffix, PASSWORD_DEFAULT), 'employe']);
    $employeeId = (int) $pdo->lastInsertId();
    $insertUser->execute(['Other asset employee ' . $suffix, 'other-asset-employee-' . $suffix . '@helpdesk-test.local', password_hash($suffix, PASSWORD_DEFAULT), 'employe']);
    $otherEmployeeId = (int) $pdo->lastInsertId();
    $insertUser->execute(['Asset technician ' . $suffix, 'asset-technician-' . $suffix . '@helpdesk-test.local', password_hash($suffix, PASSWORD_DEFAULT), 'technician']);
    $technicianId = (int) $pdo->lastInsertId();
    $insertCategory = $pdo->prepare('INSERT INTO categories (name,description) VALUES (?,?)');
    $insertCategory->execute(['Asset category ' . $suffix, 'Temporary test category']);
    $categoryId = (int) $pdo->lastInsertId();
    $insertTicket = $pdo->prepare(
        "INSERT INTO tickets (title,description,priority,status,user_id,category_id)
         VALUES (?,?,?,'ouvert',?,?)"
    );
    $insertTicket->execute(['Asset ticket ' . $suffix, 'Temporary test ticket', 'normale', $employeeId, $categoryId]);
    $ticketId = (int) $pdo->lastInsertId();

    $data = [
        'name' => 'Test laptop ' . $suffix,
        'category' => 'ordinateur_portable',
        'brand' => 'Example',
        'model' => 'Model 1',
        'serial_number' => 'serial-' . $suffix,
        'inventory_number' => 'inventory-' . $suffix,
        'purchased_on' => null,
        'purchase_price' => null,
        'warranty_until' => null,
        'status' => 'available',
        'location' => 'Bureau de test',
        'assigned_user_id' => null,
        'description' => 'Temporary test asset',
    ];
    $assetId = Asset::create($data, $adminId);
    $assert($assetId > 0, 'la création conserve l’équipement et son historique');
    $assert(
        !Asset::identifiersAvailable($data['serial_number'], null),
        'un numéro de série déjà utilisé est refusé'
    );
    $assert(
        !Asset::identifiersAvailable(null, $data['inventory_number']),
        'un numéro d’inventaire déjà utilisé est refusé'
    );

    $data['status'] = 'assigned';
    $data['assigned_user_id'] = $employeeId;
    $assert(Asset::update($assetId, $data, $adminId), 'la modification et l’attribution sont enregistrées');
    $employeeAssets = Asset::assignedToUser($employeeId);
    $assert(
        count($employeeAssets) === 1
        && (int) $employeeAssets[0]['id'] === $assetId
        && !array_key_exists('serial_number', $employeeAssets[0])
        && Asset::assignedToUser($otherEmployeeId) === [],
        'l’employé ne consulte que son matériel attribué et aucun identifiant sensible'
    );
    $assert(Asset::linkTicket($ticketId, $assetId, $adminId), 'un équipement peut être associé à un ticket');
    $assert(!Asset::linkTicket($ticketId, $assetId, $adminId), 'une association en doublon est refusée');
    $assert(count(Asset::forTicket($ticketId)) === 1, 'la fiche ticket retrouve son équipement');
    $assert(count(Asset::ticketsForAsset($assetId)) === 1, 'la fiche équipement retrouve son ticket');
    Asset::recordTicketIntervention($ticketId, $adminId);
    $assert(
        in_array('intervention', array_column(Asset::history($assetId), 'event_type'), true),
        'une intervention liée au ticket apparaît dans l’historique du matériel'
    );
    $assert(
        count(Asset::technicianSearch($suffix)) === 1
        && Asset::findForTechnician($assetId) !== null,
        'le technicien peut consulter le catalogue et le détail des équipements actifs'
    );
    $assert(
        Asset::reportIssue($assetId, $technicianId, 'Écran défectueux')
        && Asset::find($assetId)['status'] === 'repair'
        && !Asset::reportIssue($assetId, $adminId, 'Signalement interdit'),
        'un technicien actif peut signaler une panne et un administrateur ne peut pas utiliser cette action technicien'
    );
    $assert(
        count(array_filter(
            Asset::history($assetId),
            static fn(array $event): bool => $event['event_type'] === 'reported_issue'
        )) === 1,
        'le signalement de panne est inscrit dans l’historique existant du matériel'
    );
    $assert(Asset::archive($assetId, $adminId), 'l’archivage est conservé sans supprimer l’équipement');
    $assert(Asset::find($assetId)['status'] === 'archived', 'l’état archivé reste consultable');

    $search = Asset::search([
        'q' => $suffix,
        'category' => 'ordinateur_portable',
        'status' => 'archived',
        'assigned_user_id' => (string) $employeeId,
    ]);
    $assert($search['total'] === 1, 'la recherche combine le texte, la catégorie, l’état et l’utilisateur');
} finally {
    $pdo->rollBack();
}
