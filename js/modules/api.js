(function() {
    const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    // Transport ueber das app-lokale flz_shared-Browser-Bundle (shared/api-client,
    // im Template vor diesem Modul geladen). Die Fassade behaelt den App-Pfad und die
    // Ok==false-Pruefung bei 200-Antworten bei.
    const shared = (typeof window !== 'undefined' && window.OCA && window.OCA.FlzPermissionMatrix && window.OCA.FlzPermissionMatrix.Shared) || {};
    const fallbackMessage = () => translate('flz_permission_matrix', 'Anfrage fehlgeschlagen');
    const client = new shared.api.ApiClient({
        appId: 'flz_permission_matrix',
        generateUrl: (path) => (window.OC && typeof window.OC.generateUrl === 'function') ? window.OC.generateUrl(path) : path,
        requestToken: () => (window.OC ? window.OC.requestToken : ''),
        errorMessage: (data) => (data && data.message) || fallbackMessage()
    });

    function url(path) {
        return client.generateUrl(client.basePath + path);
    }

    async function request(path, options = {}) {
        const data = await client.request(path, { credentials: 'same-origin', ...options });
        if (data && data.ok === false) {
            throw new Error(data.message || fallbackMessage());
        }

        return data;
    }

    function post(path, body) {
        const payload = body instanceof URLSearchParams ? body : new URLSearchParams(body || {});

        return request(path, {
            method: 'POST',
            body: payload,
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }
        });
    }

    window.PermissionMatrix = window.PermissionMatrix || {};
    window.PermissionMatrix.api = {
        state: () => request('/api/state'),
        scan: () => post('/api/scan', { opt_in: 'true' }),
        snapshots: () => request('/api/snapshots'),
        setBaseline: (snapshotId) => post('/api/baseline/' + encodeURIComponent(snapshotId), { opt_in: 'true' }),
        clearBaseline: () => request('/api/baseline?opt_in=true', { method: 'DELETE' }),
        exportUrl: (format, snapshotId) => url('/api/export/' + encodeURIComponent(format) + (snapshotId ? '/' + encodeURIComponent(snapshotId) : '')),
        config: () => request('/api/config'),
        saveConfig: (payload) => post('/api/config', { ...(payload || {}), opt_in: 'true' }),
        brSetup: () => request('/api/br-setup'),
        saveBrSetup: (payload) => post('/api/br-setup', { member: payload.member || '', chair: payload.chair || '', deputy: payload.deputy || '', opt_in: 'true' }),
        dpoSetup: () => request('/api/dpo-setup'),
        saveDpoSetup: (payload) => post('/api/dpo-setup', { ...(payload || {}), opt_in: 'true' }),
        cellNotes: () => request('/api/cell-notes'),
        saveCellNote: (rowKey, note) => post('/api/cell-note', { row_key: rowKey, note: note || '', opt_in: 'true' }),
        deleteCellNote: (rowKey) => request('/api/cell-note/' + encodeURIComponent(rowKey) + '?opt_in=true', { method: 'DELETE' }),
        rightChanges: (from, to) => request('/api/right-changes' + (from || to ? '?' + new URLSearchParams({ ...(from ? { from } : {}), ...(to ? { to } : {}) }).toString() : '')),
        applyRightChange: (rowKey, group, action) => post('/api/right-change', { row_key: rowKey, group, action, opt_in: 'true' }),
        setRowApproval: (rowKey, approved) => post('/api/row-approval', { row_key: rowKey, approved: approved ? 'true' : 'false' }),
        saveBrNote: (rowKey, note) => post('/api/br-note', { row_key: rowKey, note: note || '' }),
        deleteBrNote: (rowKey) => request('/api/br-note/' + encodeURIComponent(rowKey), { method: 'DELETE' }),
        adminFullAccess: () => request('/api/admin/full-access'),
        activateAdminFullAccess: (targetUid, durationMinutes) => request('/api/admin/full-access', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ targetUid, durationMinutes, opt_in: true }) }),
        revokeAdminFullAccess: (targetUid) => request('/api/admin/full-access/' + encodeURIComponent(targetUid) + '?opt_in=true', { method: 'DELETE' }),
        demoInstall: () => request('/api/admin/demo-pack/install', { method: 'POST', body: JSON.stringify({ confirmed: true }) }),
        demoCleanup: () => request('/api/admin/demo-pack/cleanup', { method: 'POST', body: JSON.stringify({ confirmed: true }) })
    };
})();
