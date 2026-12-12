<?php
$hasMatrixAccess = (bool)($_['hasMatrixAccess'] ?? false);
script('flz_permission_matrix', 'shared/api-client');
script('flz_permission_matrix', 'modules/api');
script('flz_permission_matrix', 'shared/overlay');
script('flz_permission_matrix', 'admin-access');
if ($hasMatrixAccess) {
    script('flz_permission_matrix', 'shared/ui');
    script('flz_permission_matrix', 'shared/tabs');
    script('flz_permission_matrix', 'modules/render');
    script('flz_permission_matrix', 'main');
}
if ($_['can_manage'] ?? false) {
    script('flz_permission_matrix', 'admin');
    script('flz_permission_matrix', 'manage-overlay');
}
style('flz_permission_matrix', 'style');
?>

<div id="permission-matrix-app" data-can-scan="<?php p($_['can_scan'] ? '1' : '0'); ?>" data-can-manage="<?php p($_['can_manage'] ? '1' : '0'); ?>">
    <div class="orgsuite-host" data-orgsuite data-suite="ds" data-current-app="flz_permission_matrix"></div>
    <header class="pm-head">
        <div>
            <div class="pm-title-row">
                <h1>Berechtigungsmatrix</h1>
                <?php if ($_['showMissingAdminGrant'] ?? false): ?>
                    <button type="button" id="pm-admin-access-warning" class="flz-shared-warn-trigger" aria-haspopup="dialog" aria-expanded="false" aria-controls="pm-admin-access-overlay" aria-label="Fehlender fachlicher Admin-Vollzugriff: Freigabesteuerung im Overlay öffnen"><span aria-hidden="true">⚠</span></button>
                <?php endif; ?>
            </div>
            <?php if ($hasMatrixAccess): ?><p id="pm-status-line" aria-live="polite" aria-atomic="true"></p><?php endif; ?>
        </div>
        <?php if ($hasMatrixAccess): ?>
        <div class="pm-actions">
            <?php if ($_['can_scan']): ?>
                <button type="button" id="pm-run-scan">Scan</button>
            <?php endif; ?>
            <?php if ($_['can_manage']): ?>
                <button type="button" id="pm-set-baseline">Baseline</button>
                <button type="button" id="pm-open-manage" aria-haspopup="dialog" aria-expanded="false" aria-controls="pm-manage-overlay">Verwaltung</button>
            <?php endif; ?>
            <button type="button" data-export="json">JSON</button>
            <button type="button" data-export="csv">CSV</button>
            <button type="button" data-export="md">Markdown</button>
            <button type="button" data-export="html">HTML</button>
        </div>
        <?php endif; ?>
    </header>

    <?php if ($hasMatrixAccess): ?>
    <div id="pm-notice" class="pm-notice" role="status" aria-live="polite" aria-atomic="true" hidden></div>

    <?php $initialTab = ($_['can_manage'] && !(($_['br_setup']['app_configured'] ?? false))) ? 'setup' : 'overview'; ?>
    <nav class="pm-tabs" role="tablist" aria-label="Ansichten der Berechtigungsmatrix">
        <button type="button" id="pm-tab-overview" data-tab="overview" role="tab" aria-selected="<?= $initialTab === 'overview' ? 'true' : 'false' ?>" tabindex="<?= $initialTab === 'overview' ? '0' : '-1' ?>" aria-controls="pm-view-overview" class="<?= $initialTab === 'overview' ? 'active' : '' ?>">Übersicht</button>
        <button type="button" id="pm-tab-matrix" data-tab="matrix" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-matrix">Matrix</button>
        <button type="button" id="pm-tab-apps" data-tab="apps" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-apps">Apps</button>
        <button type="button" id="pm-tab-groups" data-tab="groups" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-groups">Gruppen</button>
        <button type="button" id="pm-tab-diffs" data-tab="diffs" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-diffs">Abweichungen</button>
        <button type="button" id="pm-tab-snapshots" data-tab="snapshots" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-snapshots">Snapshots</button>
        <?php if ($_['can_manage']): ?><button type="button" id="pm-tab-setup" data-tab="setup" role="tab" aria-selected="<?= $initialTab === 'setup' ? 'true' : 'false' ?>" tabindex="<?= $initialTab === 'setup' ? '0' : '-1' ?>" aria-controls="pm-view-setup" class="<?= $initialTab === 'setup' ? 'active' : '' ?>">Erststart</button><?php endif; ?>
        <?php if ($_['can_manage']): ?><button type="button" id="pm-tab-settings" data-tab="settings" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-settings">Einstellungen</button><?php endif; ?>
    </nav>

    <section id="pm-view-overview" class="pm-view <?= $initialTab === 'overview' ? 'active' : '' ?>" role="tabpanel" aria-labelledby="pm-tab-overview" <?= $initialTab === 'overview' ? '' : 'hidden' ?>>
        <div id="pm-overview"></div>
    </section>

    <?php if ($_['can_manage']): ?>
    <section id="pm-view-setup" class="pm-view <?= $initialTab === 'setup' ? 'active' : '' ?>" role="tabpanel" aria-labelledby="pm-tab-setup" <?= $initialTab === 'setup' ? '' : 'hidden' ?>>
        <div id="pm-setup"></div>
    </section>
    <?php endif; ?>

    <section id="pm-view-matrix" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-matrix" hidden>
        <div class="pm-filters">
            <label>Gruppenansicht
                <select id="pm-group-mode">
                    <option value="teams">Teams</option>
                    <option value="summary" selected>Gruppenfamilien</option>
                    <option value="raw">Rohgruppen</option>
                </select>
            </label>
            <label>App <input id="pm-filter-app" type="search"></label>
            <label>Gruppe <select id="pm-filter-group"></select></label>
            <label>Status <select id="pm-filter-status"></select></label>
            <label>Detailabdeckung
                <select id="pm-filter-coverage">
                    <option value="">Alle</option>
                    <option value="IMPLEMENTED">Vollständig</option>
                    <option value="PARTIAL">Teilweise</option>
                    <option value="UNSUPPORTED">Kein Detailadapter</option>
                    <option value="UNKNOWN">Unklar</option>
                </select>
            </label>
            <label>Text <input id="pm-filter-text" type="search"></label>
            <button type="button" id="pm-reset-filters">Filter zurücksetzen</button>
        </div>
        <div id="pm-matrix"></div>
    </section>

    <section id="pm-view-apps" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-apps" hidden>
        <div id="pm-apps"></div>
    </section>

    <section id="pm-view-groups" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-groups" hidden>
        <div id="pm-groups"></div>
    </section>

    <section id="pm-view-diffs" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-diffs" hidden>
        <div id="pm-diffs"></div>
    </section>

    <section id="pm-view-snapshots" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-snapshots" hidden>
        <div id="pm-snapshots"></div>
    </section>
    <?php if ($_['can_manage']): ?>
    <section id="pm-view-settings" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-settings" hidden>
        <?php $config = $_['config']; require __DIR__ . '/settings-form.php'; ?>
    </section>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($_['can_manage']): ?>
    <div id="pm-manage-overlay" class="flz-shared-overlay" hidden>
        <div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="pm-manage-overlay-title">
            <div class="flz-shared-overlay__head">
                <h2 id="pm-manage-overlay-title">Verwaltung der Berechtigungsmatrix</h2>
                <button type="button" id="pm-manage-overlay-close" aria-label="Schließen" title="Schließen">×</button>
            </div>
            <div class="flz-shared-overlay__content">
                <p>Alle schreibenden Aktionen der Matrix sind hier gebündelt. Sie erfordern die Gruppe „Datenschutzbeauftragte“ und ein explizites Opt-in je Aktion; jede Ausführung wird auditiert. Die Matrix selbst bleibt eine read-only Projektion der nativen Berechtigungsquellen.</p>
                <section class="pm-manage-section" aria-labelledby="pm-manage-scan-h">
                    <h3 id="pm-manage-scan-h">Scan</h3>
                    <p>Aktuellen Berechtigungsstand neu einlesen und als Snapshot speichern.</p>
                    <button type="button" data-manage-action="scan">Scan starten</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-baseline-h">
                    <h3 id="pm-manage-baseline-h">Baseline</h3>
                    <p>Aktuellen Snapshot als Vergleichs-Beline festlegen.</p>
                    <button type="button" data-manage-action="baseline">Baseline setzen</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-brsetup-h">
                    <h3 id="pm-manage-brsetup-h">BR-Gruppen</h3>
                    <p>Kanonische BR-Gruppen (Mitglieder, Vorsitz, Stellvertretung) im Erststart zuweisen.</p>
                    <button type="button" data-manage-action="br-setup">Zum Erststart</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-config-h">
                    <h3 id="pm-manage-config-h">Einstellungen</h3>
                    <p>Scan-Intervall, Exportformate und Aufbewahrungsfristen konfigurieren.</p>
                    <button type="button" data-manage-action="settings">Zu den Einstellungen</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-grant-h">
                    <h3 id="pm-manage-grant-h">Admin-Freigaben</h3>
                    <p>Zeitlich begrenzten fachlichen Admin-Vollzugriff (max. 24 Stunden) erteilen oder widerrufen.</p>
                    <button type="button" data-manage-action="admin-access" data-open-admin-access>Freigabesteuerung öffnen</button>
                </section>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (($_['showMissingAdminGrant'] ?? false) || ($_['canManageAdminAccess'] ?? false)): ?>
    <div id="pm-admin-access-overlay" class="flz-shared-overlay" hidden>
        <div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="pm-admin-access-overlay-title">
            <div class="flz-shared-overlay__head">
                <h2 id="pm-admin-access-overlay-title">Zeitlich begrenzter Admin-Vollzugriff</h2>
                <button type="button" id="pm-admin-access-overlay-close" aria-label="Schließen" title="Schließen">×</button>
            </div>
            <div class="flz-shared-overlay__content">
                <?php if ($_['showMissingAdminGrant'] ?? false): ?>
                    <div class="flz-shared-overlay__warning">
                        <strong>Kein zeitlich begrenzter fachlicher Vollzugriff aktiv.</strong>
                        <p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Mitglieder der Gruppe Datenschutzbeauftragte können eine app-lokale Freigabe von höchstens 24 Stunden erteilen.</p>
                    </div>
                <?php endif; ?>
                <?php if ($_['canManageAdminAccess'] ?? false): ?>
                    <section class="pm-access-card" aria-labelledby="pm-full-access-heading">
                        <h2 id="pm-full-access-heading">Freigabesteuerung</h2>
                        <p>Ausschließlich Mitglieder der Gruppe Datenschutzbeauftragte dürfen aktuellen Nextcloud-Administrationskonten fachlichen Vollzugriff erteilen. Maximal 24 Stunden sind zulässig.</p>
                        <form id="pm-full-access-form" class="pm-access-form">
                            <label>Admin-Benutzerkennung <input name="targetUid" required maxlength="64" autocomplete="off"></label>
                            <label>Dauer <select name="durationMinutes" required><option value="60">1 Stunde</option><option value="240">4 Stunden</option><option value="480">8 Stunden</option><option value="1440">24 Stunden</option></select></label>
                            <label><input id="pm-full-access-enabled" name="enabled" type="checkbox" required> Vollzugriff für diesen Zeitraum aktivieren</label>
                            <button type="submit">Freigabe aktivieren</button>
                        </form>
                        <p id="pm-full-access-status" role="status" aria-live="polite"></p>
                        <div class="pm-table-wrap pm-access-history" tabindex="0" role="region" aria-label="Protokollierte Admin-Vollzugriffszeiträume">
                            <table class="pm-table"><caption>Protokollierte Admin-Vollzugriffszeiträume</caption><thead><tr><th>Ziel-Admin</th><th>Freigegeben von</th><th>Von</th><th>Geplant bis</th><th>Tatsächlich bis / Status</th><th>Aktion</th></tr></thead><tbody id="pm-full-access-history"><tr><td colspan="6">Freigaben werden geladen.</td></tr></tbody></table>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
