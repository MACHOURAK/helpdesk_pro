<?php
declare(strict_types=1);

$projectRoot = dirname(__DIR__);
$index = file_get_contents($projectRoot . '/public/index.php');
$bootstrap = file_get_contents($projectRoot . '/app/bootstrap.php');
$assetModel = file_get_contents($projectRoot . '/app/Models/Asset.php');
$notificationModel = file_get_contents($projectRoot . '/app/Models/Notification.php');
$knowledgeModel = file_get_contents($projectRoot . '/app/Models/Knowledge.php');
$ticketModel = file_get_contents($projectRoot . '/app/Models/Ticket.php');
$styles = file_get_contents($projectRoot . '/public/assets/css/app.css');
$technicianMessageModelPath = $projectRoot . '/app/Models/TechnicianMessage.php';
$technicianMessageMigrationPath = $projectRoot . '/database/migration_technician_messaging.sql';

function assertRemovalCase(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'ÉCHEC - ' . $message . PHP_EOL);
        exit(1);
    }
    echo 'OK - ' . $message . PHP_EOL;
}

assertRemovalCase(
    is_string($index)
        && is_string($bootstrap)
        && is_string($assetModel)
        && is_string($notificationModel)
        && is_string($knowledgeModel)
        && is_string($ticketModel)
        && is_string($styles),
    'sources des fonctionnalités ciblées disponibles'
);

foreach (['technician-assets', 'technician-asset', 'asset-report', 'messaging', 'message-send', 'TechnicianMessage'] as $removedRoute) {
    assertRemovalCase(
        !str_contains($index, $removedRoute),
        'route, vue et menu supprimés : ' . $removedRoute
    );
}
assertRemovalCase(
    !str_contains($bootstrap, "'asset-report'") && !str_contains($bootstrap, "'message-send'"),
    'les formulaires supprimés ne sont plus acceptés par la validation POST'
);
foreach (['technicianSearch', 'findForTechnician', 'reportIssue'] as $removedMethod) {
    assertRemovalCase(
        !str_contains($assetModel, 'function ' . $removedMethod . '('),
        'méthode d’équipement technicien supprimée : ' . $removedMethod
    );
}
assertRemovalCase(
    !str_contains($notificationModel, 'markPrivateMessagesRead'),
    'la notification de messagerie ne dépend plus d’une page supprimée'
);
assertRemovalCase(
    !is_file($technicianMessageModelPath)
        && is_file($technicianMessageMigrationPath),
    'le modèle de messagerie inutilisé est supprimé et sa migration historique est conservée'
);
assertRemovalCase(
    !str_contains($knowledgeModel, 'function find(')
        && !str_contains($notificationModel, 'function unread(')
        && !str_contains($notificationModel, 'function markAllEmployeeResolutionRead(')
        && !str_contains($notificationModel, 'function markTicketAvailableRead('),
    'les méthodes de modèles sans appel applicatif ont été supprimées'
);

$dashboardStart = strpos($index, '} elseif ($action === \'dashboard\') {');
$dashboardEnd = strpos($index, '} elseif ($action === \'tickets\' && $user[\'role\'] === \'employe\')', $dashboardStart ?: 0);
$adminDashboard = $dashboardStart !== false && $dashboardEnd !== false
    ? substr($index, $dashboardStart, $dashboardEnd - $dashboardStart)
    : '';
assertRemovalCase($adminDashboard !== '', 'section du tableau de bord administrateur localisée');
foreach ([
    'Tickets créés et résolus',
    'Par statut',
    'Tickets par priorité',
    'Tickets par catégorie',
    '$priorityStatement',
    '$categoryStatement',
    '$resolutionRows',
    '$resolvedByDay',
] as $removedDashboardElement) {
    assertRemovalCase(
        !str_contains($adminDashboard, $removedDashboardElement),
        'élément de graphique supprimé du tableau de bord : ' . $removedDashboardElement
    );
}
foreach (['Utilisateurs', 'Activité des techniciens', 'Activité récente'] as $retainedDashboardElement) {
    assertRemovalCase(
        str_contains($adminDashboard, $retainedDashboardElement),
        'élément du tableau de bord conservé : ' . $retainedDashboardElement
    );
}
assertRemovalCase(
    str_contains($index, 'Ticket::dailyStats(')
        && str_contains($index, 'Évolution quotidienne des tickets créés'),
    'les statistiques quotidiennes encore utilisées par les autres espaces restent disponibles'
);

$adminSidebarStart = strpos($index, '<aside class="admin-sidebar"');
$adminSidebarEnd = strpos($index, '</nav>', $adminSidebarStart ?: 0);
$adminSidebar = $adminSidebarStart !== false && $adminSidebarEnd !== false
    ? substr($index, $adminSidebarStart, $adminSidebarEnd - $adminSidebarStart)
    : '';
assertRemovalCase($adminSidebar !== '', 'menu administrateur localisé');
foreach ([
    'Parc informatique',
    'ANALYSE',
    'action=reports',
    'SURVEILLANCE',
    'action=security',
    "'sla'",
] as $removedAdminMenuItem) {
    assertRemovalCase(
        !str_contains($adminSidebar, $removedAdminMenuItem),
        'rubrique retirée du menu administrateur : ' . $removedAdminMenuItem
    );
}
foreach (['Tableau de bord', 'Tous les tickets', 'Demandes d’approbation', 'Équipe technique', 'Journal d’activité', 'Interventions', 'Appels téléphoniques', 'Paramètres', 'Mon profil'] as $retainedAdminMenuItem) {
    assertRemovalCase(
        str_contains($adminSidebar, $retainedAdminMenuItem),
        'rubrique administrateur conservée : ' . $retainedAdminMenuItem
    );
}
assertRemovalCase(
    !str_contains($index, 'sla')
        && !str_contains($ticketModel, 'sla')
        && !str_contains($bootstrap, "'sla-save'")
        && !str_contains($styles, 'admin-status-overdue')
        && !str_contains($styles, 'is-overdue'),
    'les fonctions et interfaces SLA ont été retirées sans supprimer les tables SQL historiques'
);

assertRemovalCase(
    str_contains($index, "'assets', 'asset', 'asset-create', 'asset-update', 'asset-archive', 'asset-ticket-link'")
        && str_contains($index, "elseif (\$action === 'assets' && \$user['role'] === 'admin')")
        && str_contains($index, 'href="?action=assets"')
        && str_contains($index, 'Asset::create(')
        && str_contains($index, 'Asset::update(')
        && str_contains($index, 'Asset::archive('),
    'les routes et opérations du parc administrateur sont conservées'
);
assertRemovalCase(
    !str_contains($index, "'my-assets'")
        && !str_contains($index, 'Mon matériel')
        && !str_contains($assetModel, 'public static function assignedToUser('),
    'la page employé Mon matériel et sa méthode dédiée sont retirées'
);
assertRemovalCase(
    str_contains($index, "if (\$action === 'knowledge' && \$user['role'] === 'technician')")
        && !str_contains($index, 'href="?action=knowledge">Base de connaissances</a>')
        && !str_contains($index, '$suggestedArticles')
        && !str_contains($index, 'Ressources pour <?= e($ticket[\'category_name\'])'),
    'le centre d’aide et les suggestions de connaissances sont retirés de l’espace technicien'
);
assertRemovalCase(
    str_contains($index, 'Knowledge::search($query);')
        && str_contains($index, 'Knowledge::search($query, $categoryId)')
        && str_contains($index, 'Knowledge::create(')
        && str_contains($index, 'Knowledge::setActive('),
    'la recherche d’articles et leur administration sont conservées dans les autres espaces'
);
$employeeSidebarStart = strpos($index, '<aside class="employee-sidebar" aria-label="Navigation employé">');
$employeeSidebarEnd = strpos($index, '</nav>', $employeeSidebarStart ?: 0);
$employeeSidebar = $employeeSidebarStart !== false && $employeeSidebarEnd !== false
    ? substr($index, $employeeSidebarStart, $employeeSidebarEnd - $employeeSidebarStart)
    : '';
assertRemovalCase(
    $employeeSidebar !== ''
        && !str_contains($employeeSidebar, 'Mon matériel')
        && str_contains($employeeSidebar, 'href="?action=approvals"')
        && str_contains($employeeSidebar, 'href="?action=notifications"'),
    'le menu employé retire Mon matériel et conserve les autres accès'
);
$technicianSidebarStart = strpos($index, '<aside class="employee-sidebar" aria-label="Navigation technicien">');
$technicianSidebarEnd = strpos($index, '</nav>', $technicianSidebarStart ?: 0);
$technicianSidebar = $technicianSidebarStart !== false && $technicianSidebarEnd !== false
    ? substr($index, $technicianSidebarStart, $technicianSidebarEnd - $technicianSidebarStart)
    : '';
assertRemovalCase(
    $technicianSidebar !== ''
        && !str_contains($technicianSidebar, 'knowledge')
        && str_contains($technicianSidebar, 'href="?action=tickets"')
        && str_contains($technicianSidebar, 'href="?action=interventions"')
        && str_contains($technicianSidebar, 'href="?action=notifications"'),
    'le menu technicien ne propose plus le centre d’aide et conserve ses autres accès'
);
assertRemovalCase(
    str_contains($index, "if (in_array(\$action, \$adminOnlyActions, true) && \$user['role'] !== 'admin')")
        && str_contains($index, "'assets', 'asset', 'asset-create', 'asset-update', 'asset-archive', 'asset-ticket-link'"),
    'les routes du parc restent refusées côté serveur aux rôles non administrateurs'
);
assertRemovalCase(
    str_contains($index, "if (\$action === 'comment' && \$_SERVER['REQUEST_METHOD'] === 'POST')")
        && str_contains($index, "=== 'internal'")
        && str_contains($index, 'Ticket::commentsForUser(')
        && str_contains($ticketModel, 'public static function comments('),
    'les commentaires publics et notes internes restent en place'
);
assertRemovalCase(
    str_contains($index, 'Asset::forTicket(')
        && str_contains($index, 'Asset::availableForLink(')
        && str_contains($index, 'Asset::recordTicketIntervention('),
    'les équipements liés aux tickets et interventions conservent leurs usages partagés'
);
assertRemovalCase(
    !str_contains($styles, '.admin-chart-')
        && !str_contains($styles, '.admin-bar-chart')
        && !str_contains($styles, '.admin-distribution-row')
        && !str_contains($styles, '.admin-progress-track')
        && !str_contains($styles, '.employee-welcome')
        && !str_contains($styles, '.employee-stat-progress')
        && !str_contains($styles, '.employee-stat-waiting')
        && !str_contains($styles, '.employee-stat-resolved')
        && !str_contains($styles, '.employee-quick-link')
        && !str_contains($styles, '.employee-timeline')
        && !str_contains($styles, '.employee-activity-detail')
        && !str_contains($styles, '.technician-sidebar')
        && !str_contains($styles, '.technician-status-finished')
        && !str_contains($styles, '.technician-status-running')
        && !str_contains($styles, '.technician-status-paused')
        && !str_contains($styles, '.admin-avatar-small')
        && str_contains($styles, '.admin-horizontal-row'),
    'les styles des éléments retirés sont supprimés et ceux encore utilisés sont conservés'
);

echo 'Tous les tests statiques de suppression ciblée sont passés.' . PHP_EOL;
