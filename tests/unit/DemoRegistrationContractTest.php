<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$service = file_get_contents($root . '/lib/Service/PermissionMatrixDemoPackService.php');
$command = file_get_contents($root . '/lib/Command/SeedDemoCommand.php');
$cleanupCommand = file_get_contents($root . '/lib/Command/CleanupDemoCommand.php');
$controller = file_get_contents($root . '/lib/Controller/DemoAdminController.php');
$routes = file_get_contents($root . '/appinfo/routes.php');
$info = file_get_contents($root . '/appinfo/info.xml');
$application = file_get_contents($root . '/lib/AppInfo/Application.php');
$listener = file_get_contents($root . '/lib/Listener/DemoContentStateChangedListener.php');
$adminTemplate = file_get_contents($root . '/templates/admin.php');
$adminSettings = file_get_contents($root . '/lib/Settings/Admin.php');
$adminJs = file_get_contents($root . '/js/admin.js');
$apiJs = file_get_contents($root . '/js/modules/api.js');
$demoPanel = is_file($root . '/templates/partials/frontend/demo-panel.php')
    ? file_get_contents($root . '/templates/partials/frontend/demo-panel.php')
    : false;
foreach (['service' => $service, 'command' => $command, 'cleanupCommand' => $cleanupCommand, 'controller' => $controller, 'routes' => $routes, 'info' => $info, 'application' => $application, 'listener' => $listener, 'adminTemplate' => $adminTemplate, 'adminSettings' => $adminSettings, 'adminJs' => $adminJs, 'apiJs' => $apiJs, 'demoPanel' => $demoPanel] as $name => $content) {
    if (!is_string($content) || $content === '') throw new RuntimeException("Demo-Registrierung unvollstaendig: {$name} fehlt.");
}
foreach (['DemoAccountProvisioningService', '->provision(', '->cleanup(', "BR-Vorsitzende", 'BR-Mitglieder', "PACK_ID = 'flz_permission_matrix-demo'"] as $contract) if (!str_contains($service, $contract)) throw new RuntimeException("Demo-Pack-Vertrag fehlt: {$contract}");
foreach (['DemoContentPackInterface', 'function packId(', 'function install(', 'function cleanup(', 'function isActive(', 'function setActive(', 'demo_content_active'] as $contract) if (!str_contains($service, $contract)) throw new RuntimeException("DemoContentPackInterface-Vertrag fehlt: {$contract}");
if (str_contains($service, 'CellMapper') || str_contains($service, 'SnapshotMapper') || str_contains($service, 'AdminWriteService')) throw new RuntimeException('Das Demo-Pack darf den schreibenden Matrix-Vertrag (DP-10) nicht vorwegnehmen.');
foreach (['PermissionMatrixDemoPackService', '->install()', 'permission-matrix:demo:seed'] as $contract) if (!str_contains($command, $contract)) throw new RuntimeException("Demo-Seed-Command delegiert nicht: {$contract}");
foreach (['PermissionMatrixDemoPackService', '->cleanup()', 'permission-matrix:demo:cleanup'] as $contract) if (!str_contains($cleanupCommand, $contract)) throw new RuntimeException("Demo-Cleanup-Command delegiert nicht: {$contract}");
foreach (['/api/admin/demo-pack/install', '/api/admin/demo-pack/cleanup', "'verb' => 'POST'", 'demo_admin#install', 'demo_admin#cleanup'] as $contract) if (!str_contains($routes, $contract)) throw new RuntimeException("Demo-Route fehlt: {$contract}");
foreach (['DemoContentStateChangedEvent', 'DemoContentStateChangedListener'] as $contract) if (!str_contains($application, $contract)) throw new RuntimeException("DemoContentStateChangedEvent-Listener-Registrierung fehlt: {$contract}");
foreach (['DemoContentStateChangedEvent', 'setActive(', 'instanceof'] as $contract) if (!str_contains($listener, $contract)) throw new RuntimeException("Demo-Event-Listener fehlt: {$contract}");
foreach (['<command>OCA\\FlzPermissionMatrix\\Command\\SeedDemoCommand</command>', '<command>OCA\\FlzPermissionMatrix\\Command\\CleanupDemoCommand</command>'] as $contract) if (!str_contains($info, $contract)) throw new RuntimeException("Command-Registrierung in info.xml fehlt: {$contract}");
foreach (['private function isAdmin()', '$this->groups->isAdmin(', 'Http::STATUS_FORBIDDEN', 'function cleanup(', '$confirmed !== true', 'Http::STATUS_BAD_REQUEST'] as $contract) if (!str_contains($controller, $contract)) throw new RuntimeException("Adminschutz im Demo-Controller fehlt: {$contract}");
if (str_contains($controller, 'NoCSRFRequired')) throw new RuntimeException('Demo-Installation umgeht CSRF.');
if (str_contains($controller, 'temporaryAdminAccess')) throw new RuntimeException('Der ausschliesslich synthetische Demo-Pack darf keine fachliche Adminfreigabe verlangen.');
foreach (['demo-panel.php', "'demoActive'"] as $contract) if (!str_contains($adminTemplate . $adminSettings, $contract)) throw new RuntimeException("Demo-Adminoberflaeche fehlt: {$contract}");
foreach (['id="pm-demo-status"', 'id="pm-demo-notice"', 'id="pm-demo-confirm"', 'id="pm-demo-install"', 'id="pm-demo-cleanup-confirm"', 'id="pm-demo-cleanup"', 'aria-live="polite"', 'role="status"', 'type="checkbox"'] as $contract) if (!str_contains((string)$demoPanel, $contract)) throw new RuntimeException("Demo-Panel-Template fehlt: {$contract}");
foreach (['pm-demo-install', 'pm-demo-cleanup', '/api/admin/demo-pack/install', '/api/admin/demo-pack/cleanup', 'demoInstall', 'demoCleanup'] as $contract) if (!str_contains($adminJs . $apiJs, $contract)) throw new RuntimeException("Demo-Admin-JS fehlt: {$contract}");

echo "DemoRegistrationContractTest: OK\n";
