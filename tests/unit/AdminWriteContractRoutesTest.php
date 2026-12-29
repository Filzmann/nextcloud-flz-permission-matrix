<?php

declare(strict_types=1);

// Vertragstest: Der öffentliche Verwaltungsvertrag V1 (AdminWriteContract) deckt genau
// die schreibenden Routen der App ab; jeder Schreibendpunkt bleibt CSRF-geschützt
// (kein NoCSRFRequired) und nutzt eine deklarierte Domäne des AdminWriteService.
// Ebene: statischer Routen-/Vertragstest. Beweist: Abdeckung und CSRF-Attribut.
// Beweist nicht: Laufzeitverhalten (siehe AdminWriteContractTest / ApiControllerAccessTest).

$appRoot = dirname(__DIR__, 2);
$routes = require $appRoot . '/appinfo/routes.php';
$contract = \OCA\FlzPermissionMatrix\PublicApi\V1\AdminWriteContract::class;
$service = \OCA\FlzPermissionMatrix\Service\AdminWriteService::class;

assertSameValue('1.0', $contract::VERSION, 'Der Verwaltungsvertrag muss versioniert V1 sein.');
assertSameValue(['config', 'baseline', 'scan', 'admin_grant', 'cell_note', 'right_change'], $contract::domains(), 'Der Vertrag muss genau die sechs Verwaltungsdomänen führen (BPM-CELL-EDIT 2026-12-28: cell_note; BPM-RIGHT-CHANGE 2026-12-29: right_change ergänzt).');
assertSameValue($contract::domains(), $service::DOMAINS, 'Vertrag und Service müssen dieselben Domänen führen.');

$writeRoutes = [];
foreach ($routes['routes'] as $route) {
    $verb = $route['verb'] ?? '';
    if ($verb === 'GET') {
        continue;
    }
    $writeRoutes[$route['name']] = ['verb' => $verb, 'url' => $route['url']];
}
assertSameValue(
    ['api#scan', 'api#setBaseline', 'api#clearBaseline', 'config#save', 'br_setup#save', 'dpo_setup#save', 'cell_note#save', 'cell_note#delete', 'right_change#apply', 'api#setRowApproval', 'br_note#save', 'br_note#delete', 'temporary_admin_access#activate', 'temporary_admin_access#revoke', 'demo_admin#install', 'demo_admin#cleanup'],
    array_keys($writeRoutes),
    'Genau die sechzehn bekannten Schreibendpunkte dürfen existieren (DP-10 Lifecycle 2026-12-19: api#clearBaseline ergänzt; BPM-DPO-FIRSTSTART 2026-12-28: dpo_setup#save ergänzt; BPM-CELL-EDIT 2026-12-28: cell_note#save und cell_note#delete ergänzt; BPM-RIGHT-CHANGE 2026-12-29: right_change#apply ergänzt; BPM-ROW-APPROVAL 2026-12-29: api#setRowApproval ergänzt; BPM-BR-NOTE 2026-12-29: br_note#save und br_note#delete ergänzt).'
);

// Die Demo-Pack-Schreibendpunkte gehören nicht zum öffentlichen AdminWriteContract V1
// (keine Vertragsdomäne), sind aber serverseitig admin-geschützt und CSRF-geschützt.
assertSameValue(
    ['demo_admin#install', 'demo_admin#cleanup'],
    array_values(array_filter(array_keys($writeRoutes), static fn(string $name): bool => str_starts_with($name, 'demo_admin#'))),
    'Die Demo-Schreibendpunkte müssen als solche erkennbar sein.'
);

$expectedDomains = [
    'api#scan' => 'scan',
    'api#setBaseline' => 'baseline',
    'api#clearBaseline' => 'baseline',
    'config#save' => 'config',
    'br_setup#save' => 'config',
    'dpo_setup#save' => 'config',
    'cell_note#save' => 'cell_note',
    'cell_note#delete' => 'cell_note',
    'right_change#apply' => 'right_change',
    'api#setRowApproval' => 'right_change',
    'br_note#save' => 'cell_note',
    'br_note#delete' => 'cell_note',
    'temporary_admin_access#activate' => 'admin_grant',
    'temporary_admin_access#revoke' => 'admin_grant',
];
foreach ($expectedDomains as $routeName => $domain) {
    assertSameValue(true, in_array($domain, $contract::domains(), true), sprintf('Die Route %s muss einer Vertragsdomäne zugeordnet sein.', $routeName));
}

// CSRF: kein Schreibendpunkt darf NoCSRFRequired tragen.
$controllers = [
    'api' => $appRoot . '/lib/Controller/ApiController.php',
    'config' => $appRoot . '/lib/Controller/ConfigController.php',
    'br_setup' => $appRoot . '/lib/Controller/BrSetupController.php',
    'dpo_setup' => $appRoot . '/lib/Controller/DpoSetupController.php',
    'cell_note' => $appRoot . '/lib/Controller/CellNoteController.php',
    'right_change' => $appRoot . '/lib/Controller/RightChangeController.php',
    'temporary_admin_access' => $appRoot . '/lib/Controller/TemporaryAdminAccessController.php',
];
$writeMethods = [
    'api' => ['scan', 'setBaseline', 'clearBaseline'],
    'config' => ['save'],
    'br_setup' => ['save'],
    'dpo_setup' => ['save'],
    'cell_note' => ['save', 'delete'],
    'right_change' => ['apply'],
    'temporary_admin_access' => ['activate', 'revoke'],
];
foreach ($controllers as $prefix => $file) {
    $source = file_get_contents($file);
    assertSameValue(true, is_string($source), 'Controller ' . $file . ' muss lesbar sein.');
    foreach ($writeMethods[$prefix] as $method) {
        $pattern = '/((?:\s*#\[[^\]]*\])*)\s*public function ' . preg_quote($method, '/') . '\s*\(/';
        $found = preg_match($pattern, $source, $matches);
        assertSameValue(true, $found === 1, sprintf('Methode %s#%s muss existieren.', $prefix, $method));
        $attributes = $matches[1] ?? '';
        assertSameValue(true,
            !str_contains($attributes, 'NoCSRFRequired'),
            sprintf('Schreibendpunkt %s#%s muss CSRF-Schutz behalten.', $prefix, $method)
        );
        assertSameValue(true,
            str_contains($source, "assertOptIn('" . $expectedDomains[$prefix . '#' . $method] . "'"),
            sprintf('Schreibendpunkt %s#%s muss das Opt-in der Domäne prüfen.', $prefix, $method)
        );
    }
}

// Demo-Pack-Schreibendpunkte: kein NoCSRFRequired, serverseitiger Admin-Check, kein Opt-in-Vertrag.
$demoSource = file_get_contents($appRoot . '/lib/Controller/DemoAdminController.php');
assertSameValue(true, is_string($demoSource), 'DemoAdminController muss lesbar sein.');
foreach (['install', 'cleanup'] as $method) {
    $pattern = '/((?:\s*#\[[^\]]*\])*)\s*public function ' . preg_quote($method, '/') . '\s*\(/';
    $found = preg_match($pattern, $demoSource, $matches);
    assertSameValue(true, $found === 1, sprintf('Methode demo_admin#%s muss existieren.', $method));
    assertSameValue(true,
        !str_contains($matches[1] ?? '', 'NoCSRFRequired'),
        sprintf('Schreibendpunkt demo_admin#%s muss CSRF-Schutz behalten.', $method)
    );
}
assertSameValue(true, str_contains($demoSource, '$this->groups->isAdmin('), 'demo_admin muss den serverseitigen Admin-Check verwenden.');
assertSameValue(true, str_contains($demoSource, '$confirmed !== true'), 'demo_admin muss die ausdrückliche Bestätigung verlangen.');
assertSameValue(false, str_contains($demoSource, 'assertOptIn('), 'demo_admin darf nicht dem AdminWriteContract V1 unterliegen.');

echo 'AdminWriteContract routes test passed' . PHP_EOL;
