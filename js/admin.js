(function() {
    const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    const api = window.PermissionMatrix ? window.PermissionMatrix.api : null;

    function byId(id) {
        return document.getElementById(id);
    }

    function notice(message, type = 'info') {
        const box = byId('pm-admin-notice');
        box.textContent = message;
        box.className = `pm-notice pm-notice-${type}`;
        box.setAttribute('role', type === 'error' ? 'alert' : 'status');
        box.hidden = !message;
    }

    function formPayload(form) {
        const data = new FormData(form);
        return new URLSearchParams({
            scan_interval: data.get('scan_interval') || 'daily',
            strict_mode: data.has('strict_mode') ? '1' : '0',
            include_users: data.has('include_users') ? '1' : '0',
            redact_paths: data.has('redact_paths') ? '1' : '0',
            include_share_metadata: data.has('include_share_metadata') ? '1' : '0',
            export_formats: data.get('export_formats') || 'md,csv,json,html',
            retention: data.get('retention') || '50',
            export_metadata_retention_days: data.get('export_metadata_retention_days') || '180',
            audit_retention_days: data.get('audit_retention_days') || '180'
        });
    }

    function init() {
        const form = byId('pm-admin-form');
        if (form && api) {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                try {
                    await api.saveConfig(formPayload(form));
                    notice(translate('flz_permission_matrix', 'Gespeichert.'), 'success');
                } catch (error) {
                    notice(error.message || translate('flz_permission_matrix', 'Speichern fehlgeschlagen.'), 'error');
                }
            });
        }
        initDemo();
    }

    function setDemoStatus(text) {
        const status = byId('pm-demo-status');
        if (status) status.textContent = text;
    }

    function demoNotice(message, type = 'info') {
        const box = byId('pm-demo-notice');
        if (!box) return;
        box.textContent = message;
        box.className = `pm-notice pm-notice-${type}`;
        box.hidden = !message;
    }

    function wireDemoAction(confirmBox, actionButton, action, pendingText, successText, failureText, onSuccess) {
        if (!confirmBox || !actionButton || !api) return;
        confirmBox.addEventListener('change', () => { actionButton.disabled = !confirmBox.checked; });
        actionButton.addEventListener('click', async () => {
            if (!confirmBox.checked || actionButton.disabled) return;
            actionButton.disabled = true;
            demoNotice(pendingText);
            try {
                const response = await action();
                demoNotice(successText(response), 'success');
                confirmBox.checked = false;
                if (onSuccess) onSuccess(response);
            } catch (error) {
                demoNotice(error.message || failureText, 'error');
                actionButton.disabled = false;
            }
        });
    }

    function initDemo() {
        const installConfirm = byId('pm-demo-confirm');
        const installButton = byId('pm-demo-install');
        const cleanupConfirm = byId('pm-demo-cleanup-confirm');
        const cleanupButton = byId('pm-demo-cleanup');
        if (!installConfirm || !installButton || !cleanupConfirm || !cleanupButton) return;
        wireDemoAction(
            installConfirm,
            installButton,
            () => api.demoInstall(),
            translate('flz_permission_matrix', 'Demo-Pack wird installiert …'),
            () => translate('flz_permission_matrix', 'Demo-Pack wurde als Demo-Gruppe mit Demokonten angelegt.'),
            translate('flz_permission_matrix', 'Das Demo-Pack konnte nicht installiert werden.'),
            () => setDemoStatus(translate('flz_permission_matrix', 'Demo-Pack ist aktiv.'))
        );
        wireDemoAction(
            cleanupConfirm,
            cleanupButton,
            () => api.demoCleanup(),
            translate('flz_permission_matrix', 'Demo-Pack wird entfernt …'),
            () => translate('flz_permission_matrix', 'Demo-Pack wurde entfernt.'),
            translate('flz_permission_matrix', 'Das Demo-Pack konnte nicht entfernt werden.'),
            () => setDemoStatus(translate('flz_permission_matrix', 'Demo-Pack ist nicht aktiv.'))
        );
    }

    document.addEventListener('DOMContentLoaded', init);
})();
