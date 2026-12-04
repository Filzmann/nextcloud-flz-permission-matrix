(function() {
    const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    const base = '/apps/flz_permission_matrix';

    function url(path) {
        if (window.OC && typeof window.OC.generateUrl === 'function') {
            return window.OC.generateUrl(base + path);
        }

        return base + path;
    }

    async function request(path, options = {}) {
        const headers = options.headers || {};
        if (options.method && options.method !== 'GET') {
            headers.requesttoken = window.OC ? window.OC.requestToken : '';
        }
        const response = await fetch(url(path), { credentials: 'same-origin', ...options, headers });
        const data = await response.json();
        if (!response.ok || data.ok === false) {
            throw new Error(data.message || translate('flz_permission_matrix', 'Anfrage fehlgeschlagen'));
        }

        return data;
    }

    function post(path, body) {
        const headers = { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' };
        const payload = body instanceof URLSearchParams ? body : new URLSearchParams(body || {});

        return request(path, { method: 'POST', body: payload, headers });
    }

    window.PermissionMatrix = window.PermissionMatrix || {};
    window.PermissionMatrix.api = {
        state: () => request('/api/state'),
        scan: () => post('/api/scan', { opt_in: 'true' }),
        snapshots: () => request('/api/snapshots'),
        setBaseline: (snapshotId) => post('/api/baseline/' + encodeURIComponent(snapshotId), { opt_in: 'true' }),
        exportUrl: (format, snapshotId) => url('/api/export/' + encodeURIComponent(format) + (snapshotId ? '/' + encodeURIComponent(snapshotId) : '')),
        config: () => request('/api/config'),
        saveConfig: (payload) => post('/api/config', { ...(payload || {}), opt_in: 'true' }),
        adminFullAccess: () => request('/api/admin/full-access'),
        activateAdminFullAccess: (targetUid, durationMinutes) => request('/api/admin/full-access', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ targetUid, durationMinutes, opt_in: true }) }),
        revokeAdminFullAccess: (targetUid) => request('/api/admin/full-access/' + encodeURIComponent(targetUid) + '?opt_in=true', { method: 'DELETE' })
    };
})();
