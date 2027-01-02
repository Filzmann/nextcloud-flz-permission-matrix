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

// Apps-Ansicht: kompakte Positivliste der aktivierten Apps, Details aufklappbar,
// Export als CSV/PDF, keine Abdeckungs-Anzeige (die liegt in der Matrix).

const snapshot = {
    snapshot_id: 'pm-apps-test',
    created_at: '2027-01-02T12:00:00+00:00',
    nextcloud_version: '35.0.4',
    groups: ['Betriebsrat'],
    group_catalog: [{ key: 'Betriebsrat', label: 'Betriebsrat', type: 'group', groups: ['Betriebsrat'], count: 1 }],
    summary: { compliance_status: 'green', group_count: 1, group_family_count: 0, app_count: 2, object_count: 0, warning_count: 0, unsupported_count: 0 },
    metadata: {},
    apps: [
        { app_id: 'files', display_name: 'Dateien', version: '1.0', enabled: true, restricted: false, groups: [], source: 'shipped' },
        { app_id: 'brstunden', display_name: 'BR-Stunden', version: '0.9.0', enabled: true, restricted: true, groups: ['Betriebsrat'], source: 'custom' }
    ],
    matrix: []
};

const html = render.renderApps(snapshot);
assert(html.includes('data-app-details="files"'), 'Jede aktivierte App braucht einen Aufklapp-Trigger.');
assert(html.includes('data-app-details="brstunden"'), 'Auch gruppenbeschränkte Apps müssen gelistet sein.');
assert(html.includes('data-app-details-panel="files"'), 'Der Detailbereich muss pro App vorhanden sein.');
assert(html.includes('hidden'), 'Details müssen initial eingeklappt (hidden) sein.');
assert(html.includes('aria-expanded="false"'), 'Trigger muss aria-expanded=false tragen.');
assert(html.includes('data-export="apps-csv"'), 'Apps-Export als CSV muss angeboten werden.');
assert(html.includes('data-export="apps-pdf"'), 'Apps-Export als PDF muss angeboten werden.');
assert(!html.includes('pm-cluster-table'), 'Die Apps-Ansicht darf keine Abdeckungs-Cluster zeigen (Coverage liegt in der Matrix).');
assert(html.includes('BR-Stunden') && html.includes('Dateien'), 'Anzeigenamen müssen sichtbar sein.');

const emptyHtml = render.renderApps({ ...snapshot, apps: [] });
assert(emptyHtml.includes('Keine aktivierten Apps'), 'Ohne aktivierte Apps muss ein leerer Hinweis erscheinen.');

console.log('Apps view smoke test passed.');
