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
assertSameValue(['config', 'baseline', 'scan', 'admin_grant'], $contract::domains(), 'Der Vertrag muss genau die vier Verwaltungsdomänen führen.');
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
    ['api#scan', 'api#setBaseline', 'config#save', 'br_setup#save', 'temporary_admin_access#activate', 'temporary_admin_access#revoke'],
    array_keys($writeRoutes),
    'Genau die sechs bekannten Schreibendpunkte dürfen existieren.'
);

$expectedDomains = [
    'api#scan' => 'scan',
    'api#setBaseline' => 'baseline',
    'config#save' => 'config',
    'br_setup#save' => 'config',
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
    'temporary_admin_access' => $appRoot . '/lib/Controller/TemporaryAdminAccessController.php',
];
$writeMethods = [
    'api' => ['scan', 'setBaseline'],
    'config' => ['save'],
    'br_setup' => ['save'],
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

echo 'AdminWriteContract routes test passed' . PHP_EOL;
