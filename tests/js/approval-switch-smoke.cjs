const assert = require('assert');

global.window = {};
global.document = {
    getElementById() {
        return { innerHTML: '', value: '' };
    }
};

require('../../js/shared/ui.js');
require('../../js/modules/render.js');

const render = window.PermissionMatrix.render;

// BR-Freigabe-Switch: Zustand kommt aus der BR-Registry (approvedRowKeys), nicht
// aus dem abgeleiteten Zeilenstatus — sonst laesst sich ein ON-Schalter nicht
// umlegen, weil applyApprovals serverseitig nur hochstuft.
// Beweist nicht: echtes Browser-Rendering.

const rowApproved = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const rowNotApproved = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const snapshot = {
    snapshot_id: 'pm-approval-test',
    created_at: '2027-01-02T12:00:00+00:00',
    nextcloud_version: '35.0.4',
    groups: ['Betriebsrat'],
    group_catalog: [{ key: 'Betriebsrat', label: 'Betriebsrat', type: 'group', groups: ['Betriebsrat'], count: 1 }],
    summary: { compliance_status: 'green', group_count: 1, group_family_count: 0, app_count: 1, object_count: 2, warning_count: 0, unsupported_count: 0 },
    metadata: {},
    apps: [],
    matrix: [
        { row_key: rowApproved, object_type: 'AppPermission', app_id: 'flztest', object: 'Flztest', detail: 'Zeile A', permission_type: 'Recht A', status: 'APPROVED', source: 'permission-provider:v1', confidence: 'high', cells: { Betriebsrat: 'X' }, access_rules: [] },
        { row_key: rowNotApproved, object_type: 'AppPermission', app_id: 'flztest', object: 'Flztest', detail: 'Zeile B', permission_type: 'Recht B', status: 'NOT_APPROVED', source: 'permission-provider:v1', confidence: 'high', cells: { Betriebsrat: '-' }, access_rules: [] }
    ]
};

const filters = { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '', collapsedApps: [] };

// Registry enthaelt nur Zeile B: Schalter B an, Schalter A aus — unabhaengig vom Status.
const html = render.renderMatrix(snapshot, filters, { canManage: false, canApprove: true, cellNotes: {}, brNotes: {}, rowChanges: {}, writableRows: null, approvedRowKeys: [rowNotApproved] });
const switchA = html.match(new RegExp(`aria-checked="(\\w+)"[^>]*data-row-approval="${rowApproved}"`));
const switchB = html.match(new RegExp(`aria-checked="(\\w+)"[^>]*data-row-approval="${rowNotApproved}"`));
assert(switchA, 'Zeile A muss einen Switch tragen.');
assert(switchB, 'Zeile B muss einen Switch tragen.');
assert.strictEqual(switchA[1], 'false', 'Status APPROVED ohne Registry-Eintrag muss den Schalter AUS zeigen.');
assert.strictEqual(switchB[1], 'true', 'Registry-Eintrag muss den Schalter AN zeigen (auch bei Status NOT_APPROVED).');

// Ohne Registry-Option: Fallback auf Status (Bestandsschutz fuer bestehende Aufrufe).
const fallback = render.renderMatrix(snapshot, filters, { canManage: false, canApprove: true, cellNotes: {}, brNotes: {}, rowChanges: {}, writableRows: null });
assert(fallback.includes(`data-row-approval="${rowApproved}"`), 'Fallback rendert weiterhin den Switch.');

console.log('Approval switch smoke test passed.');
