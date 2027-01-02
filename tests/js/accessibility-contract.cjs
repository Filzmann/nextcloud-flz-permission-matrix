const assert = require('assert');
const { readFileSync } = require('fs');
const { join } = require('path');

const root = join(__dirname, '..', '..');
const template = (() => { const index = readFileSync(join(root, 'templates', 'index.php'), 'utf8');
  return index.replace(/require __DIR__ \. '(\/partials\/[^']+\.php)';/g, (_, p) => readFileSync(join(root, 'templates' + p), 'utf8')); })();
const adminTemplate = readFileSync(join(root, 'templates', 'admin.php'), 'utf8');
const settingsForm = readFileSync(join(root, 'templates', 'partials', 'frontend', 'settings-form.php'), 'utf8');
const main = readFileSync(join(root, 'js', 'main.js'), 'utf8');
const admin = readFileSync(join(root, 'js', 'admin.js'), 'utf8');
const adminAccess = readFileSync(join(root, 'js', 'admin-access.js'), 'utf8');
const bundleOverlay = readFileSync(join(root, 'js', 'shared', 'overlay.js'), 'utf8');
const bundleTabs = readFileSync(join(root, 'js', 'shared', 'tabs.js'), 'utf8');
const bundleApiClient = readFileSync(join(root, 'js', 'shared', 'api-client.js'), 'utf8');
const bundleUi = readFileSync(join(root, 'js', 'shared', 'ui.js'), 'utf8');
const apiModule = readFileSync(join(root, 'js', 'modules', 'api.js'), 'utf8');
const renderModule = readFileSync(join(root, 'js', 'modules', 'render.js'), 'utf8');
const style = readFileSync(join(root, 'css', 'style.css'), 'utf8');
const info = readFileSync(join(root, 'appinfo', 'info.xml'), 'utf8');

assert(template.includes('aria-controls="pm-view-matrix"'));
assert(template.includes('aria-controls="pm-view-settings"'));
assert(template.includes('id="pm-view-settings" class="pm-view <?= $initialTab === \'settings\' ? \'active\' : \'\' ?>" role="tabpanel"'));
assert(template.includes("require __DIR__ . '/settings-form.php'"));
assert(adminTemplate.includes("require __DIR__ . '/partials/frontend/settings-form.php'"));
assert(template.includes('aria-labelledby="pm-tab-matrix" hidden'));
assert(template.includes('class="pm-tabs flz-tabs" role="tablist"'));
assert(template.includes('<div id="permission-matrix-app" class="flz-app-shell"'));
assert(template.includes("script('flz_permission_matrix', 'shared/app-shell')"));
assert(template.includes("script('flz_permission_matrix', 'shared/components')"), 'templates/index.php: shared/components (Browser-Bundle 0.6.0) wird nicht app-lokal geladen.');
assert(template.indexOf("script('flz_permission_matrix', 'shared/components')") > template.indexOf("script('flz_permission_matrix', 'shared/app-shell')"), 'shared/components wird nicht nach shared/app-shell geladen.');
assert(adminTemplate.includes("script('flz_permission_matrix', 'shared/components')"), 'templates/admin.php: shared/components (Browser-Bundle 0.6.0) fehlt am Admin-Panel.');
const bundleAppShell = readFileSync(join(root, 'js', 'shared', 'app-shell.js'), 'utf8');
for (const contract of ['.flz-app-shell{', '.flz-app-shell [hidden]', '.flz-app-shell :focus-visible', '.flz-tabs{', '.flz-tabs [role="tab"]', '.flz-tabs [role="tab"][aria-selected="true"]']) {
    assert(bundleAppShell.includes(contract), `App-Shell-Vertrag fehlt in shared/app-shell.js: ${contract}`);
}
// Genau ein Tab ist initial aktiv: serverseitig gerechnet ($initialTab), die übrigen
// Tabs tragen aria-selected="false" tabindex="-1". Erststart und Einstellungen sind
// zusammengelegt: bei offenem Erststart ($setupOpen) ist der Einstellungen-Tab initial
// aktiv und alle uebrigen Tabs sind deaktiviert.
assert(template.includes("<?php $setupOpen = ($_['can_manage'] && !(($_['br_setup']['app_configured'] ?? false))); $initialTab = $setupOpen ? 'settings' : 'overview'; ?>"));
assert(template.includes('id="pm-tab-overview" data-tab="overview" role="tab" aria-selected="<?= $initialTab === \'overview\' ? \'true\' : \'false\' ?>"'), 'Uebersicht-Tab traegt den initialen aria-selected.');
const overviewTabLine = template.split('\n').find((line) => line.includes('id="pm-tab-overview"'));
assert(overviewTabLine && overviewTabLine.includes("<?= $setupOpen ? 'disabled aria-disabled=\"true\"' : '' ?>"), 'Uebersicht-Tab ist bei offenem Erststart deaktiviert.');
assert(!template.includes('pm-tab-setup'), 'Der eigene Erststart-Tab ist in den Einstellungen aufgegangen.');
assert(!template.includes('view-setup.php'), 'view-setup.php wird nicht mehr inkludiert.');
assert(template.includes('id="pm-tab-settings" data-tab="settings" role="tab" aria-selected="<?= $initialTab === \'settings\' ? \'true\' : \'false\' ?>" tabindex="<?= $initialTab === \'settings\' ? \'0\' : \'-1\' ?>"'));
assert(template.includes('id="pm-view-settings" class="pm-view <?= $initialTab === \'settings\' ? \'active\' : \'\' ?>" role="tabpanel" aria-labelledby="pm-tab-settings"'));
assert(template.includes('id="pm-view-overview" class="pm-view <?= $initialTab === \'overview\' ? \'active\' : \'\' ?>" role="tabpanel" aria-labelledby="pm-tab-overview"'));
assert(template.includes('id="pm-setup"'), 'Die Erststart-Boxen liegen jetzt in der Einstellungen-Ansicht.');
assert(template.includes('id="pm-dpo-setup"'), 'Die DPO-Erststart-Box liegt jetzt in der Einstellungen-Ansicht.');
assert((template.match(/aria-selected="<\?= \$initialTab/g) || []).length === 2, 'nur Uebersicht und Einstellungen duerfen den initialen Tab wechseln');
assert((template.match(/<\?= \$setupOpen \? 'disabled aria-disabled="true"' : '' \?>/g) || []).length >= 6, 'bei offenem Erststart sind alle Tabs ausser Einstellungen deaktiviert');
// Der Abweichungen-Tab ist in den Matrix-Badges/API/Export aufgegangen
assert(!template.includes('pm-tab-diffs'), 'Der Abweichungen-Tab entfaellt (Diffs bleiben ueber Matrix-Badges, API und Export sichtbar).');
assert(!template.includes('view-diffs.php'), 'view-diffs.php wird nicht mehr inkludiert.');
assert(!renderModule.includes('function renderDiffs'), 'render.js exportiert renderDiffs nicht mehr.');
assert(main.includes('function applySetupGate'), 'main.js schaltet die Tab-Sperre nach abgeschlossenem Erststart wieder frei (applySetupGate).');
assert(bundleTabs.includes('disabled'), 'shared/tabs.js ignoriert deaktivierte Tabs bei Klick und Tastatur.');
assert(style.includes('.flz-tabs [role="tab"][disabled]'), 'Deaktivierte Tabs haben einen sichtbaren Disabled-Stil.');
assert(template.includes('role="tabpanel"'));
assert(template.includes('id="pm-reset-filters"'));
assert(template.includes('<option value="teams">Teams</option>'));
assert(template.includes('id="pm-notice" class="pm-notice" role="status" aria-live="polite"'));
assert(template.includes('data-can-scan="<?php p($_[\'can_scan\'] ? \'1\' : \'0\'); ?>"'));
assert(/<\?php if \(\$_\['can_scan'\]\): \?>\s*<button type="button" id="pm-run-scan">Scan<\/button>/s.test(template));
// Baseline-Aktionen liegen in der Snapshots-Ansicht (je Snapshot), nicht in der Kopfzeile
assert(!template.includes('id="pm-set-baseline"'), 'Kein Baseline-Button mehr in der Kopfzeile.');
assert(!template.includes('id="pm-clear-baseline"'), 'Kein Baseline-Entfernen-Button mehr in der Kopfzeile.');
assert(renderModule.includes('data-baseline-id'), 'Snapshots-Ansicht bietet "als Baseline" pro Snapshot.');
assert(renderModule.includes('data-clear-baseline'), 'Snapshots-Ansicht bietet "Baseline entfernen" an der Baseline-Zeile.');
// NEW-Zeilen tragen ein schraeges Ecken-Banner an der Detailzelle
assert(renderModule.includes('pm-new-ribbon'), 'NEW-Zeilen rendern das Ecken-Banner in der Detailzelle.');
assert(style.includes('.pm-new-ribbon'), 'Das NEW-Ecken-Banner hat einen sichtbaren Stil.');
assert(!template.includes("script('orgsuite', 'suite-navigation')"));
assert(!template.includes("style('orgsuite', 'suite-navigation')"));
assert(template.includes('data-orgsuite data-suite="ds" data-current-app="flz_permission_matrix"'));
assert(!template.includes('data-suite="flz"') && !template.includes('data-suite="br"'));
assert(info.includes('<id>flz_permission_matrix</id>'));
assert(info.includes('<namespace>FlzPermissionMatrix</namespace>'));
assert(!info.includes('<app>orgsuite</app>'));
assert(!settingsForm.includes('name="viewer_groups[]"'));
assert(!settingsForm.includes('name="admin_groups[]"'));
assert(settingsForm.includes('BR-Mitglieder'));
assert(settingsForm.includes('Datenschutzbeauftragte'));
assert(settingsForm.includes('nicht in dieser App geändert'));
assert(settingsForm.includes('name="export_metadata_retention_days"'));
assert(settingsForm.includes('name="audit_retention_days"'));
assert(settingsForm.includes('Keine automatische Löschung'));
assert(!info.includes('<navigations>'));
assert(settingsForm.includes('id="pm-admin-notice" class="pm-notice" role="status" aria-live="polite"'));
// Tab-Verhalten kommt aus shared.ui.Tabs (Bundle 0.4.0): aria-selected/tabindex-
// Roving und Panel-Umschaltung sitzen im Bundle, main.js verdrahtet nur noch
// tablistSelector '.pm-tabs' + onChange (CSS-Klasse .active) + ArrowUp/ArrowDown.
assert(main.includes('new Tabs({ tablistSelector: \'.pm-tabs\', onChange: syncTabClasses })'));
assert(main.includes("document.querySelector('.pm-tabs').addEventListener('keydown', handleTabKeydown)"));
assert(main.includes('tabs.activate(buttons[targetIndex], true)'));
assert(main.includes('syncTabClasses'));
assert(!main.includes("querySelectorAll('.pm-tabs [role=\"tab\"]')"), 'main.js darf die Tab-Logik nicht mehr selbst per querySelectorAll verdrahten.');
assert(!main.includes('function activateTab('), 'activateTab ist in shared.ui.Tabs gewandert.');
assert(bundleTabs.includes("tab.setAttribute('aria-selected', selected ? 'true' : 'false')"));
assert(bundleTabs.includes("tab.setAttribute('tabindex', selected ? '0' : '-1')"));
assert(bundleTabs.includes('panel.hidden = !selected'));
assert(bundleTabs.includes("this.tablistSelector = options.tablistSelector || '[role=\"tablist\"]'"));
assert(bundleTabs.includes("event.key === 'ArrowRight'") && bundleTabs.includes("event.key === 'Home'"));
assert(main.includes("render.byId('pm-reset-filters').addEventListener('click', resetFilters)"));
assert(main.includes("state.canScan = Boolean(data.can_scan)"));
assert(main.includes("event.target.closest('[data-app-toggle]')"));
assert(main.includes('render.bindMatrixScrollTrack(matrix)'));
assert(main.includes('render.bindStickyMatrixHeader(matrix)'), 'Matrix-Kopfzeile muss beim vertikalen Scroll sichtbar bleiben (App-Root scrollt vertikal, Wrap nur horizontal).');
assert(main.includes("event.target.closest('[data-group-focus]')"));
assert(main.includes("type === 'error' ? 'alert' : 'status'"));
// Script-Includes: Bundle-Module jeweils vor ihrem Consumer im Template
assert(template.indexOf("script('flz_permission_matrix', 'shared/api-client')") > -1
    && template.indexOf("script('flz_permission_matrix', 'shared/api-client')") < template.indexOf("script('flz_permission_matrix', 'modules/api')"));
assert(template.indexOf("script('flz_permission_matrix', 'shared/ui')") > -1
    && template.indexOf("script('flz_permission_matrix', 'shared/ui')") < template.indexOf("script('flz_permission_matrix', 'modules/render')"));
assert(template.indexOf("script('flz_permission_matrix', 'shared/tabs')") > -1
    && template.indexOf("script('flz_permission_matrix', 'shared/tabs')") < template.indexOf("script('flz_permission_matrix', 'main')"));
assert(adminTemplate.indexOf("script('flz_permission_matrix', 'shared/api-client')") > -1
    && adminTemplate.indexOf("script('flz_permission_matrix', 'shared/api-client')") < adminTemplate.indexOf("script('flz_permission_matrix', 'modules/api')"));
// Transport ueber shared.api.ApiClient, esc() ueber shared.ui.esc
assert(apiModule.includes('new shared.api.ApiClient({'));
assert(apiModule.includes("appId: 'flz_permission_matrix'"));
assert(apiModule.includes('client.request(path'));
assert(apiModule.includes("'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'"));
assert(apiModule.includes('data.ok === false'), 'Ok==false-Pruefung bei 200-Antworten bleibt in der Fassade.');
assert(!apiModule.includes('await fetch('), 'Kein hand-rolled fetch mehr in modules/api.js.');
assert(bundleApiClient.includes('class ApiClient'));
assert(renderModule.includes('shared.ui.esc'));
assert(!renderModule.includes('function esc('), 'Lokale esc()-Kopie in modules/render.js entfernt.');
assert(bundleUi.includes('function esc(value)'));
assert(admin.includes("type === 'error' ? 'alert' : 'status'"));
assert(admin.includes("export_metadata_retention_days: data.get('export_metadata_retention_days') || '180'"));
assert(admin.includes("audit_retention_days: data.get('audit_retention_days') || '180'"));
assert(template.includes("script('flz_permission_matrix', 'admin-access')"));
assert(adminAccess.includes('AdminAccessOverlay'));
assert(bundleOverlay.includes("isError ? 'alert' : 'status'"));
assert(template.includes("script('flz_permission_matrix', 'shared/overlay')"));
assert(template.includes('class="flz-shared-warn-trigger"'));
// Das Admin-Access-Overlay wird serverseitig als shared UI-Element (flz_shared) gerendert:
// das Partial delegiert an AdminAccessOverlay::render, die Overlay-Shell liegt im Vendor-Bundle.
const overlayPartial = readFileSync(join(root, 'templates', 'partials', 'frontend', 'admin-access-overlay.php'), 'utf8');
const vendorOverlayElement = readFileSync(join(root, 'vendor', 'flz-shared', 'php', 'src', 'Ui', 'AdminAccessOverlay.php'), 'utf8');
assert(overlayPartial.includes('AdminAccessOverlay::render'), 'Das Overlay-Partial muss an das shared UI-Element delegieren.');
assert(vendorOverlayElement.includes('class="flz-shared-overlay"'), 'Die Overlay-Shell (flz-shared-overlay) muss im Vendor-Bundle liegen.');
assert(!adminTemplate.includes('pm-full-access-form'));
assert(!style.includes('#content'));
// Shell-Basis kommt aus .flz-app-shell (js/shared/app-shell.js): Die App-Root-Regel
// enthaelt nur noch das app-spezifische padding, keine Basis-Deklarationen mehr.
assert(/#permission-matrix-app\s*\{[^}]*padding:\s*12px 16px 32px;[^}]*\}/s.test(style), 'App-Root-Regel mit app-spezifischem padding muss existieren.');
assert(/#permission-matrix-app\s*\{[^}]*scroll-snap-type:\s*y proximity[^}]*\}/s.test(style), 'App-Root braucht scroll-snap-type: y proximity (sanftes Zeilensnapping).');
assert(!/#permission-matrix-app\s*\{[^}]*(box-sizing|width|max-width|height|min-height|overflow-y|overflow-x|background|color)\s*:/s.test(style), 'App-Root darf die Shell-Basis nicht duplizieren.');
assert(!style.includes('#permission-matrix-app button:focus-visible'), 'Root-scoped Fokus-Regel kommt aus .flz-app-shell :focus-visible.');
assert(/\.flz-box\.pm-admin\s*\{[^}]*width:\s*100%[^}]*max-width:\s*none/s.test(style));
// overflow-x:auto des Tabellen-Wrappers kommt aus .flz-table-wrap (js/shared/components.js).
const bundleComponents = readFileSync(join(root, 'js', 'shared', 'components.js'), 'utf8');
assert(/\.flz-table-wrap\{overflow-x:\s*auto;?\}/.test(bundleComponents), 'Komponenten-Basis stellt overflow-x des Tabellen-Wrappers nicht bereit.');
assert(/\.pm-table-wrap\s*\{[^}]*overflow-y:\s*visible[^}]*max-width:\s*100%/s.test(style));
assert(/\.pm-table td\.pm-detail-cell\s*\{[^}]*white-space:\s*normal[^}]*overflow-wrap:\s*break-word/s.test(style), 'Detailzellen muessen umbrechen, damit Text nicht in Nachbarspalten ueberlappt.');
assert(!/\.pm-matrix-scroll-track:focus-visible/s.test(style), 'Fokus-Coverage fuer Scroll-Track/Wrap kommt aus .flz-app-shell :focus-visible.');
assert(!style.includes('max-height: calc(100vh - 300px)'));
assert(/\.pm-head\s*\{[^}]*gap:\s*8px[^}]*margin-bottom:\s*8px/s.test(style));
assert(/\.pm-filters\s*\{[^}]*gap:\s*6px[^}]*margin-bottom:\s*8px/s.test(style));
assert(/\.pm-access-notice\s*\{[^}]*margin-bottom:\s*8px[^}]*padding:\s*10px/s.test(style));
assert(/\.flz-box\.pm-access-card\s*\{[^}]*margin-bottom:\s*8px[^}]*padding:\s*10px/s.test(style));
assert(/\.pm-notice\s*\{[^}]*margin:\s*6px 0 8px[^}]*padding:\s*6px 8px/s.test(style));

console.log('Permission Matrix accessibility contract test passed.');
