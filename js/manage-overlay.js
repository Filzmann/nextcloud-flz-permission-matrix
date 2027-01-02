// Verwaltungs-Overlay (DP-10): bündelt die schreibenden Aktionen der Matrix
// (Scan, Baseline, Einstellungen, Admin-Freigaben) in einem zugänglichen Dialog.
// Tastatur/Fokus, Escape und Fokus-Rückgabe kommen aus der Shared-Overlay-Komponente.
(function() {
    function byId(id) {
        return document.getElementById(id);
    }

    function init() {
        const overlayEl = byId('pm-manage-overlay');
        const Shared = window.OCA && window.OCA.FlzPermissionMatrix && window.OCA.FlzPermissionMatrix.Shared && window.OCA.FlzPermissionMatrix.Shared.ui;
        if (!overlayEl || !Shared || !Shared.Overlay) {
            return;
        }
        const overlay = new Shared.Overlay({
            overlayId: 'pm-manage-overlay',
            triggerId: 'pm-open-manage',
            closeId: 'pm-manage-overlay-close',
        });
        overlayEl.addEventListener('click', event => {
            const target = event.target && typeof event.target.closest === 'function'
                ? event.target.closest('[data-manage-action]')
                : null;
            if (!target) {
                return;
            }
            const action = target.getAttribute('data-manage-action');
            if (action === 'scan') {
                const scan = byId('pm-run-scan');
                if (scan) scan.click();
            } else if (action === 'baseline' || action === 'baseline-clear') {
                // Baseline-Aktionen liegen in der Snapshots-Ansicht (je Snapshot setzbar/entfernbar)
                overlay.close();
                const snapshotsTab = byId('pm-tab-snapshots');
                if (snapshotsTab) snapshotsTab.click();
            } else if (action === 'settings') {
                overlay.close();
                const tab = byId('pm-tab-settings');
                if (tab) tab.click();
            } else if (action === 'br-setup') {
                // Erststart liegt jetzt in den Einstellungen
                overlay.close();
                const settingsTab = byId('pm-tab-settings');
                if (settingsTab) settingsTab.click();
            } else if (action === 'admin-access') {
                // data-open-admin-access wird von der AdminAccessOverlay-Komponente geöffnet
                overlay.close();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
