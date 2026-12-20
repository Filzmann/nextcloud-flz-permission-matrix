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
        <div class="pm-actions flz-buttonset">
            <?php if ($_['can_scan']): ?>
                <button type="button" id="pm-run-scan">Scan</button>
            <?php endif; ?>
            <?php if ($_['can_manage']): ?>
                <button type="button" id="pm-set-baseline">Baseline</button>
                <button type="button" id="pm-clear-baseline">Baseline entfernen</button>
                <button type="button" id="pm-open-manage" aria-haspopup="dialog" aria-expanded="false" aria-controls="pm-manage-overlay">Verwaltung</button>
            <?php endif; ?>
            <button type="button" data-export="json">JSON</button>
            <button type="button" data-export="csv">CSV</button>
            <button type="button" data-export="md">Markdown</button>
            <button type="button" data-export="html">HTML</button>
        </div>
        <?php endif; ?>
    </header>

