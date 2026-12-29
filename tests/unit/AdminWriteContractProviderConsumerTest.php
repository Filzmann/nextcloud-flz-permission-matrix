<?php

declare(strict_types=1);

// Provider- und Consumer-Vertragstest fuer den oeffentlichen opt-in V1-Vertrag
// (OCA\FlzPermissionMatrix\PublicApi\V1\AdminWriteContract + AdminWriteService).
//
// Provider-Sicht: Der Vertrag ist das veroeffentlichte Artefakt — Version, Domaenen
// und WRITE_ROUTES muessen stabil bleiben und jede schreibende Route der App
// abdecken (additiv; ADR 0005: keine Breaking Changes an oeffentlichen APIs).
// Consumer-Sicht: Ein Consumer, der ausschliesslich den Vertrag liest, muss jeden
// Schreibzugriff ohne explizites Opt-in ablehnen und jede Aenderung als
// Audit-Details mit Alt-/Neuwert abbilden koennen.
//
// Ebene: statischer Vertragstest gegen appinfo/routes.php + Service-Fakes.
// Beweist: Vertragsstabilitaet, Routen-Abdeckung, Opt-in-Deny, Audit-Detailform.
// Beweist nicht: Laufzeitverhalten (siehe AdminWriteContractTest / AdminWriteLifecycleTest).

namespace OCA\FlzPermissionMatrix\Exception {
    if (!class_exists(OptInMissingException::class)) {
        class OptInMissingException extends \InvalidArgumentException {}
    }
}

namespace {
    use OCA\FlzPermissionMatrix\Exception\OptInMissingException;
    use OCA\FlzPermissionMatrix\PublicApi\V1\AdminWriteContract;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;

    $appRoot = dirname(__DIR__, 2);
    $routes = require $appRoot . '/appinfo/routes.php';

    // --- Provider: Vertrag bleibt V1-stabil und versioniert ---
    assertSameValue('1.0', AdminWriteContract::VERSION, 'Der oeffentliche Verwaltungsvertrag muss versioniert bleiben.');
    assertSameValue(['config', 'baseline', 'scan', 'admin_grant', 'cell_note', 'right_change'], AdminWriteContract::domains(), 'Die sechs Verwaltungsdomaenen duerfen sich nicht aendern (BPM-CELL-EDIT 2026-12-28: cell_note; BPM-RIGHT-CHANGE 2026-12-29: right_change additiv ergänzt).');
    assertSameValue(AdminWriteContract::domains(), AdminWriteService::DOMAINS, 'Vertrag und Service muessen dieselben Domaenen fuehren.');

    // --- Provider: jede schreibende Route der App ist vom Vertrag abgedeckt ---
    $writeRoutes = [];
    foreach ($routes['routes'] as $route) {
        if (($route['verb'] ?? '') === 'GET') {
            continue;
        }
        $writeRoutes[$route['name']] = $route['verb'] . ' /apps/flz_permission_matrix' . $route['url'];
    }
    assertSameValue(
        [
            'api#scan',
            'api#setBaseline',
            'api#clearBaseline',
            'config#save',
            'br_setup#save',
            'dpo_setup#save',
            'cell_note#save',
            'cell_note#delete',
            'right_change#apply',
            'api#setRowApproval',
            'br_note#save',
            'br_note#delete',
            'temporary_admin_access#activate',
            'temporary_admin_access#revoke',
            'demo_admin#install',
            'demo_admin#cleanup',
        ],
        array_keys($writeRoutes),
        'Genau die sechzehn bekannten Schreibendpunkte duerfen existieren (DP-10 Lifecycle: api#clearBaseline ergaenzt; BPM-DPO-FIRSTSTART 2026-12-28: dpo_setup#save ergaenzt; BPM-CELL-EDIT 2026-12-28: cell_note#save und cell_note#delete ergaenzt; BPM-RIGHT-CHANGE 2026-12-29: right_change#apply ergaenzt; BPM-ROW-APPROVAL 2026-12-29: api#setRowApproval ergaenzt; BPM-BR-NOTE 2026-12-29: br_note#save und br_note#delete ergaenzt).'
    );
    // Die Demo-Pack-Schreibendpunkte (DC-01) bleiben bewusst ausserhalb des Vertrags.
    $contractRoutes = implode("\n", AdminWriteContract::WRITE_ROUTES);
    foreach (['demo_admin#install', 'demo_admin#cleanup'] as $demoRoute) {
        assertSameValue(false, str_contains($contractRoutes, $writeRoutes[$demoRoute]), 'Demo-Pack-Route ' . $demoRoute . ' darf nicht Teil des AdminWriteContract V1 sein (DC-01 bleibt unberuehrt).');
    }
    // Jeder Vertrags-Schreibzugriff muss in den App-Routen auffindbar sein.
    $expectedMapping = [
        'config' => ['POST /apps/flz_permission_matrix/api/config', 'POST /apps/flz_permission_matrix/api/dpo-setup'],
        'baseline' => [
            'POST /apps/flz_permission_matrix/api/baseline/{snapshotId}',
            'DELETE /apps/flz_permission_matrix/api/baseline',
        ],
        'scan' => ['POST /apps/flz_permission_matrix/api/scan'],
        'admin_grant' => [
            'POST /apps/flz_permission_matrix/api/admin/full-access',
            'DELETE /apps/flz_permission_matrix/api/admin/full-access/{targetUid}',
        ],
        'cell_note' => [
            'POST /apps/flz_permission_matrix/api/cell-note',
            'DELETE /apps/flz_permission_matrix/api/cell-note/{rowKey}',
        ],
        'right_change' => [
            'POST /apps/flz_permission_matrix/api/right-change',
        ],
    ];
    foreach ($expectedMapping as $domain => $expected) {
        foreach ($expected as $routeDesc) {
            assertSameValue(true, in_array($routeDesc, $writeRoutes, true), 'Vertrags-Schreibzugriff ' . $routeDesc . ' (Domaene ' . $domain . ') muss als Route existieren.');
            $path = substr($routeDesc, (int)strpos($routeDesc, '/apps/'));
            $advertised = str_replace(['[', ']'], '', AdminWriteContract::WRITE_ROUTES[$domain]);
            assertSameValue(true, str_contains($advertised, $path), 'Vertrag Domaene ' . $domain . ' muss ' . $path . ' werben.');
        }
    }
    // DP-10 Lifecycle: die Baseline-Domaene muss Anlegen/Aendern (POST) UND Entfernen (DELETE) anbieten.
    assertSameValue(true, str_contains(AdminWriteContract::WRITE_ROUTES['baseline'], 'DELETE'), 'Die Baseline-Domaene muss das Entfernen (DELETE) als Vertragsbestandteil fuehren.');
    assertSameValue(true, str_contains(AdminWriteContract::WRITE_ROUTES['baseline'], 'POST'), 'Die Baseline-Domaene muss das Anlegen/Aendern (POST) weiterhin fuehren.');

    // --- Consumer: ein nur den Vertrag nutzender Consumer lehnt fehlendes Opt-in ab ---
    $service = new AdminWriteService();
    foreach (AdminWriteContract::domains() as $domain) {
        $service->assertOptIn($domain, true);
        $service->assertOptIn($domain, 'true');
        foreach ([null, false, '0', '1', 1, 'yes', 'on', []] as $badValue) {
            $thrown = false;
            try {
                $service->assertOptIn($domain, $badValue);
            } catch (OptInMissingException) {
                $thrown = true;
            }
            assertSameValue(true, $thrown, 'Consumer: Opt-in ' . var_export($badValue, true) . ' darf in Domaene ' . $domain . ' nicht akzeptiert werden.');
        }
    }
    $thrown = false;
    try {
        $service->assertOptIn('matrix', true);
    } catch (OptInMissingException) {
        $thrown = true;
    }
    assertSameValue(true, $thrown, 'Consumer: Unbekannte Domaenen duerfen nicht schreibbar sein (deny by default).');

    // --- Consumer: Audit-Detailform mit Domaene und Alt-/Neuwert bleibt stabil ---
    $details = $service->changeDetails('baseline', ['baseline_snapshot' => 'snap-1'], ['baseline_snapshot' => '']);
    assertSameValue(['domain' => 'baseline', 'changes' => ['baseline_snapshot' => ['old' => 'snap-1', 'new' => '']]], $details, 'Consumer: changeDetails muss Domaene und Alt-/Neuwert liefern.');
    $unchanged = $service->changeDetails('config', ['retention' => 50], ['retention' => 50]);
    assertSameValue(['domain' => 'config', 'changes' => []], $unchanged, 'Consumer: Unveraenderte Werte duerfen nicht als Aenderung ausgewiesen werden.');

    echo 'Admin write contract provider/consumer tests passed' . PHP_EOL;
}
