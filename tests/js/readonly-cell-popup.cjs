const assert = require('assert');

global.window = { PermissionMatrix: { api: {}, render: {} } };
global.document = {
    getElementById() {
        return { innerHTML: '', value: '' };
    },
    addEventListener() {}
};

// gleiches Lade-Reihenfolge wie im Template: shared/ui vor modules/render
require('../../js/shared/ui.js');
require('../../js/modules/render.js');
require('../../js/main.js');

const render = window.PermissionMatrix.render;

// Read-only-Zellen (kein data-cell-right) müssen klickbar sein und einen
// data-cell-readonly-Trigger mit aria-label tragen, damit main.js das
// Erklärungs-Popup öffnen kann. Beweist nicht: echtes Browser-Rendering.

const rowA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const rowB = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const snapshot = {
    snapshot_id: 'pm-readonly-test',
    created_at: '2027-01-02T12:00:00+00:00',
    nextcloud_version: '35.0.4',
    groups: ['Betriebsrat'],
    group_catalog: [
        { key: 'Betriebsrat', label: 'Betriebsrat', type: 'group', groups: ['Betriebsrat'], count: 1 }
    ],
    summary: { compliance_status: 'green', group_count: 1, group_family_count: 0, app_count: 1, object_count: 2, warning_count: 0, unsupported_count: 0 },
    metadata: {},
    matrix: [
        {
            row_key: rowA,
            object_type: 'AppPermission',
            app_id: 'flztest',
            object: 'Flztest',
            detail: 'App-Nutzung',
            permission_type: 'Test-Recht',
            status: 'APPROVED',
            source: 'permission-provider:v1',
            confidence: 'high',
            cells: { Betriebsrat: 'X' },
            access_rules: []
        },
        {
            row_key: rowB,
            object_type: 'App',
            app_id: 'deck',
            object: 'Deck <Test>',
            detail: 'Globale Nextcloud-Policy',
            permission_type: 'App-Verfügbarkeit',
            status: 'APPROVED',
            source: 'core-app-config',
            confidence: 'high',
            cells: { Betriebsrat: '-' },
            access_rules: []
        }
    ]
};

const filters = { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '', collapsedApps: [] };

// canManage + Zeile in writableRows: schreibbar, kein readonly-Trigger.
const manageHtml = render.renderMatrix(snapshot, filters, { canManage: true, canApprove: false, cellNotes: {}, brNotes: {}, rowChanges: {}, writableRows: [rowA] });
assert(manageHtml.includes(`data-cell-right="${rowA}"`), 'schreibbare Zeile muss data-cell-right tragen.');
assert(!manageHtml.includes(`data-cell-readonly="${rowA}"`), 'schreibbare Zeile darf keinen readonly-Trigger tragen.');
assert(manageHtml.includes(`data-cell-readonly="${rowB}"`), 'nicht schreibbare Zeile muss data-cell-readonly tragen.');
assert(manageHtml.includes('pm-cell-readonly'), 'nicht schreibbare Zelle muss die Klasse pm-cell-readonly tragen.');
assert(manageHtml.includes('Warum kann dieses Recht nicht geändert werden?'), 'readonly-Trigger braucht ein aria-label mit der Popup-Frage.');

// canManage false: gar nichts schreibbar, alle Zellen mit readonly-Trigger.
const viewHtml = render.renderMatrix(snapshot, filters, { canManage: false, canApprove: true, cellNotes: {}, brNotes: {}, rowChanges: {}, writableRows: null });
assert(!viewHtml.includes('data-cell-right'), 'ohne canManage darf kein data-cell-right vergeben werden.');
assert(viewHtml.includes(`data-cell-readonly="${rowA}"`), 'auch bei canManage=false muss der readonly-Trigger gesetzt sein.');
assert(viewHtml.includes(`data-cell-readonly="${rowB}"`), 'jede nicht änderbare Zelle braucht den readonly-Trigger.');

// Popup-Begründung: zwei getrennte Gründe (keine Änderungsberechtigung vs. Zeile nicht matrix-schreibbar).
const readonly = window.PermissionMatrix.readonly;
assert(readonly && typeof readonly.reason === 'function', 'main.js muss readonly.reason exportieren.');
const reasonNoManage = readonly.reason(false);
const reasonNoWriter = readonly.reason(true);
assert(reasonNoManage.length > 0 && reasonNoWriter.length > 0, 'Beide Gründe müssen einen Text liefern.');
assert.notStrictEqual(reasonNoManage, reasonNoWriter, 'Die Gründe müssen sich unterscheiden.');
assert(reasonNoManage.includes('Berechtigung'), 'Grund ohne canManage muss die fehlende Berechtigung nennen.');
assert(reasonNoWriter.includes('App') || reasonNoWriter.includes('Nextcloud'), 'Grund ohne Writer muss die verwaltende Stelle nennen.');

console.log('Readonly cell popup smoke test passed.');
