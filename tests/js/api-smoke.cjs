const assert = require('assert');

// Transport-Vertrag der Endpoint-Fassade js/modules/api.js auf shared.api.ApiClient:
// URL-Erzeugung, requesttoken, credentials, form-urlencoded-POST (Header merged nach
// dem JSON-Default des ApiClient), JSON-POST, ok===false bei 200, Fehler-Fallback.

const requests = [];
let nextResponse = { ok: true, status: 200, payload: { ok: true } };

global.window = {
    fetch: async (url, options = {}) => {
        requests.push([url, options]);
        return {
            ok: nextResponse.ok,
            status: nextResponse.status,
            text: async () => JSON.stringify(nextResponse.payload),
        };
    },
};
global.OC = { generateUrl: (path) => '/index.php' + path, requestToken: 'smoke-token' };
global.window.OC = global.OC;

// gleiche Laderreihenfolge wie im Template: shared/api-client vor modules/api
require('../../js/shared/api-client.js');
require('../../js/modules/api.js');

const api = window.PermissionMatrix.api;
const base = '/index.php/apps/flz_permission_matrix';

(async () => {
    // GET: URL + requesttoken + credentials
    nextResponse = { ok: true, status: 200, payload: { ok: true, snapshot: null } };
    const state = await api.state();
    assert.strictEqual(requests[0][0], `${base}/api/state`);
    assert.strictEqual(requests[0][1].headers.requesttoken, 'smoke-token');
    assert.strictEqual(requests[0][1].credentials, 'same-origin');
    assert.deepStrictEqual(state, { ok: true, snapshot: null });

    // POST form-urlencoded: Content-Type aus options.headers gewinnt gegen JSON-Default
    nextResponse = { ok: true, status: 200, payload: { ok: true } };
    await api.scan();
    const scanReq = requests[1][1];
    assert.strictEqual(requests[1][0], `${base}/api/scan`);
    assert.strictEqual(scanReq.method, 'POST');
    assert.strictEqual(scanReq.headers['Content-Type'], 'application/x-www-form-urlencoded;charset=UTF-8');
    assert.strictEqual(scanReq.headers.requesttoken, 'smoke-token');
    assert.ok(scanReq.body instanceof URLSearchParams, 'Body bleibt URLSearchParams.');
    assert.strictEqual(scanReq.body.get('opt_in'), 'true');

    // POST JSON (Admin-Freigabe): Content-Type json bleibt, Body ist JSON-String
    await api.activateAdminFullAccess('admin1', 60);
    const grantReq = requests[2][1];
    assert.strictEqual(requests[2][0], `${base}/api/admin/full-access`);
    assert.strictEqual(grantReq.headers['Content-Type'], 'application/json');
    assert.deepStrictEqual(JSON.parse(grantReq.body), { targetUid: 'admin1', durationMinutes: 60, opt_in: true });

    // DELETE mit Query-Parameter
    await api.revokeAdminFullAccess('adm in');
    assert.strictEqual(requests[3][0], `${base}/api/admin/full-access/adm%20in?opt_in=true`);
    assert.strictEqual(requests[3][1].method, 'DELETE');

    // DELETE Baseline entfernen (DP-10 Lifecycle): Opt-in als Query-Parameter
    await api.clearBaseline();
    assert.strictEqual(requests[4][0], `${base}/api/baseline?opt_in=true`);
    assert.strictEqual(requests[4][1].method, 'DELETE');
    assert.strictEqual(requests[4][1].headers.requesttoken, 'smoke-token');

    // exportUrl nutzt dieselbe URL-Erzeugung
    assert.strictEqual(api.exportUrl('md', 'snap 1'), `${base}/api/export/md/snap%201`);
    assert.strictEqual(api.exportUrl('csv', null), `${base}/api/export/csv`);

    // 200 mit ok===false muss in der Fassade werfen (ApiClient prueft nur !response.ok)
    nextResponse = { ok: true, status: 200, payload: { ok: false, message: 'Opt-in fehlt.' } };
    await assert.rejects(() => api.snapshots(), (error) => error.message === 'Opt-in fehlt.');

    // !response.ok: serverseitige Meldung aus data.message
    nextResponse = { ok: false, status: 403, payload: { message: 'Zugriff verweigert.' } };
    await assert.rejects(() => api.state(), (error) => error.message === 'Zugriff verweigert.' && error.status === 403);

    // !response.ok ohne Meldung: uebersetzte Fallback-Meldung ueber errorMessage-Option
    nextResponse = { ok: false, status: 500, payload: {} };
    await assert.rejects(() => api.state(), (error) => error.message === 'Anfrage fehlgeschlagen');

    console.log('Permission Matrix api facade smoke test passed.');
})().catch((error) => { console.error(error); process.exit(1); });
