const assert = require('assert');

global.window = {};
global.document = {
    getElementById() {
        return { innerHTML: '', value: '' };
    }
};

// gleiches Lade-Reihenfolge wie im Template: shared/ui vor modules/render
require('../../js/shared/ui.js');
require('../../js/modules/render.js');

const snapshot = {
    snapshot_id: 'pm-test',
    created_at: '2026-07-05T12:00:00+00:00',
    nextcloud_version: '34.0.0',
    groups: ['Betriebsrat', 'IKT-Ausschuss', 'flz-ASN-Ada', 'flz-ASN-Berta', 'flz-EB-Ada'],
    group_catalog: [
        { key: 'family:flzplaner_assistance_teams', label: 'Assistent*innen', full_label: 'Filzmann Assistenzplanung · Assistenznehmer-Teams', type: 'family', groups: ['flz-ASN-Ada', 'flz-ASN-Berta'], count: 2, members: [
            { group: 'flz-ASN-Ada', label: 'Team Ada · Assistenz', team: 'Ada', role: 'assistant' },
            { group: 'flz-ASN-Berta', label: 'Team Berta · Assistenz', team: 'Berta', role: 'assistant' }
        ] },
        { key: 'family:flzplaner_eb_roles', label: 'Filzmann Assistenzplanung · Einsatzbegleitung', type: 'family', groups: ['flz-EB-Ada'], count: 1, members: [
            { group: 'flz-EB-Ada', label: 'Rolle EB · Ada', team: null, role: 'eb' }
        ] },
        { key: 'Betriebsrat', label: 'Betriebsrat', type: 'group', groups: ['Betriebsrat'], count: 1, meaning_status: 'UNKNOWN' },
        { key: 'IKT-Ausschuss', label: 'IKT-Ausschuss', type: 'group', groups: ['IKT-Ausschuss'], count: 1, meaning_status: 'KNOWN' },
        { key: 'family:flzplaner_mixed', label: 'Team Gemischt · Kombination', type: 'family', groups: ['flz-MIX-A', 'flz-MIX-B'], count: 2, members: [
            { group: 'flz-MIX-A', label: 'Team Gemischt · Assistenz', team: 'Gemischt', role: 'assistant' },
            { group: 'flz-MIX-B', label: 'Team Gemischt · Einsatzbegleitung', team: 'Gemischt', role: 'eb' }
        ] },
        { key: 'Bereich Nordost', label: 'Bereich · Nordost', type: 'group', semantic_type: 'area', semantic_key: 'nordost', groups: ['Bereich Nordost'], count: 1 },
        { key: 'Bereich West', label: 'Bereich · West', type: 'group', semantic_type: 'area', semantic_key: 'west', groups: ['Bereich West'], count: 1 },
        { key: 'Büroorganisation', label: 'Rolle · Büroorganisation', type: 'group', semantic_type: 'role', semantic_key: 'buero_organisation', groups: ['Büroorganisation'], count: 1 },
        { key: 'Büroleitung', label: 'Rolle · Büroleitung', type: 'group', semantic_type: 'role', semantic_key: 'bueroleitung', groups: ['Büroleitung'], count: 1 },
        { key: 'Einsatzbegleitung', label: 'Rolle · Einsatzbegleitung', type: 'group', semantic_type: 'role', semantic_key: 'eb', groups: ['Einsatzbegleitung'], count: 1 }
    ],
    summary: { compliance_status: 'yellow', group_count: 4, group_family_count: 1, app_count: 1, object_count: 1, warning_count: 1, unsupported_count: 1 },
    metadata: { organization_snapshot: { status: 'VALID', contract_version: 1, definition_version: 4, checksum: 'abc123' } },
    warnings: ['Deck <unklar>'],
    unsupported_apps: ['deck'],
    adapter_status: [
        { app_id: 'deck', adapter: 'GenericAppAdapter', status: 'AVAILABILITY_ONLY', confidence: 'high', warnings: [] },
        { app_id: 'deck', adapter: 'AdapterCatalogService', status: 'UNSUPPORTED', confidence: 'low', warnings: ['Keine Detailrechte'] },
        { app_id: 'flztest', adapter: 'GenericAppAdapter', status: 'AVAILABILITY_ONLY', confidence: 'high', warnings: [] },
        { app_id: 'flztest', adapter: 'PermissionProviderAdapter', status: 'SUPPORTED', confidence: 'high', warnings: [] },
        { app_id: 'coreapp', adapter: 'GenericAppAdapter', status: 'UNSUPPORTED', confidence: 'high', warnings: ['Keine Detailrechte auswertbar.'] }
    ],
    apps: [
        { app_id: 'deck', display_name: 'Deck <Test>', version: '1.0', source: 'appstore', restricted: true, groups: ['IKT-Ausschuss'] },
        { app_id: 'flztest', display_name: 'Flztest', version: '1.0', source: 'custom', restricted: false, groups: [] },
        { app_id: 'coreapp', display_name: 'Kern-App', version: '1.0', source: 'shipped', restricted: false, groups: [] }
    ],
    matrix: [{
        object_type: 'App',
        app_id: 'deck',
        object: 'Deck <Test>',
        detail: 'App-Nutzung',
        permission_type: 'App-Verfuegbarkeit',
        status: 'NEW',
        source: 'core-app-config',
        confidence: 'high',
        cells: { Betriebsrat: '-', 'IKT-Ausschuss': 'X', 'flz-ASN-Ada': 'X', 'flz-ASN-Berta': '-', 'flz-EB-Ada': 'X' },
        access_rules: [{
            permission: 'app.use', effect: 'allow', scope: 'app:deck',
            condition: { operator: 'group', group_id: 'IKT-Ausschuss' },
            condition_text: 'Gruppe IKT-Ausschuss', condition_text_residual: '', source: 'core-app-config', confidence: 'high'
        }]
    },
    {
        object_type: 'App',
        app_id: 'flztest',
        object: 'Flztest',
        detail: 'App-Nutzung',
        permission_type: 'App-Verfuegbarkeit',
        status: 'NEW',
        source: 'core-app-config',
        confidence: 'high',
        cells: { Betriebsrat: 'X', 'IKT-Ausschuss': 'X', 'flz-ASN-Ada': 'X', 'flz-ASN-Berta': 'X', 'flz-EB-Ada': 'X' },
        access_rules: []
    },
    {
        object_type: 'AppPermission',
        app_id: 'flztest',
        object: 'flztest',
        detail: 'Providerabdeckung',
        permission_type: 'Test-Recht',
        status: 'NEW',
        source: 'permission-provider:v1',
        confidence: 'high',
        cells: { Betriebsrat: 'X', 'IKT-Ausschuss': '-', 'flz-ASN-Ada': '-', 'flz-ASN-Berta': '-', 'flz-EB-Ada': '-' },
        access_rules: [{
            permission: 'flztest.use', effect: 'allow', scope: 'app:flztest',
            condition: { operator: 'group', group_id: 'Betriebsrat' },
            condition_text: 'Gruppe Betriebsrat', condition_text_residual: '', source: 'permission-provider:v1', confidence: 'high'
        }]
    },
    {
        object_type: 'Administration',
        app_id: 'flztest',
        object: 'Konfiguration',
        detail: 'Einstellungen',
        permission_type: 'Admin-Recht',
        status: 'NEW',
        source: 'permission-provider:v1',
        confidence: 'high',
        cells: { Betriebsrat: '-', 'IKT-Ausschuss': 'X', 'flz-ASN-Ada': '-', 'flz-ASN-Berta': '-', 'flz-EB-Ada': '-' },
        access_rules: []
    },
    {
        object_type: 'Administration',
        app_id: 'flztest',
        object: 'Bereichskonfiguration',
        detail: 'Aktive Bereiche verwalten',
        permission_type: 'Bereiche konfigurieren',
        status: 'NEW',
        source: 'permission-provider:v1',
        confidence: 'high',
        cells: { Betriebsrat: '-', 'IKT-Ausschuss': '-', 'flz-ASN-Ada': '-', 'flz-ASN-Berta': '-', 'flz-EB-Ada': '-' },
        access_rules: [{
            permission: 'flztest.bereiche.manage', effect: 'allow', scope: 'app-settings',
            condition: { operator: 'nextcloud-admin' },
            condition_text: 'Nextcloud-Administration', condition_text_residual: '', source: 'flztest:AccessService', confidence: 'high'
        }]
    },
    {
        object_type: 'Sprechstundenbuch',
        app_id: 'flztest',
        object: 'Bearbeiter einladen',
        detail: 'Weitere BR-Mitglieder einladen',
        permission_type: 'Bearbeiter einladen',
        status: 'NEW',
        source: 'permission-provider:v1',
        confidence: 'high',
        cells: { Betriebsrat: 'X', 'IKT-Ausschuss': 'AND', 'flz-ASN-Ada': '-', 'flz-ASN-Berta': '-', 'flz-EB-Ada': '-' },
        access_rules: [{
            permission: 'flztest.invite', effect: 'allow', scope: 'app:flztest',
            condition: { operator: 'all', children: [{ operator: 'group', group_id: 'Betriebsrat' }, { operator: 'self' }] },
            condition_text: '(Gruppe Betriebsrat UND Eigene Person oder eigenes Objekt)',
            condition_text_residual: '',
            source: 'flztest:AccessService', confidence: 'high'
        }]
    },
    {
        object_type: 'App',
        app_id: 'coreapp',
        object: 'Kern-App',
        detail: 'App-Nutzung',
        permission_type: 'App-Verfuegbarkeit',
        status: 'NEW',
        source: 'core-app-config',
        confidence: 'high',
        cells: { Betriebsrat: 'X', 'IKT-Ausschuss': 'X', 'flz-ASN-Ada': '-', 'flz-ASN-Berta': '-', 'flz-EB-Ada': '-' },
        access_rules: []
    }],
    diff_to_baseline: [{ severity: 'critical', type: 'APP_GROUP_EXPANDED', message: 'Deck <Test>', old: '-', new: 'X', group: 'Betriebsrat' }]
};

const render = window.PermissionMatrix.render;
const overview = render.renderOverview(snapshot);
const matrix = render.renderMatrix(snapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' });
const rawMatrix = render.renderMatrix(snapshot, { app: '', group: '', groupMode: 'raw', status: '', text: '' });
const teamMatrix = render.renderMatrix(snapshot, { app: '', group: '', groupMode: 'teams', status: '', text: '' });
const collapsedMatrix = render.renderMatrix(snapshot, { app: '', group: '', groupMode: 'teams', status: '', text: '', collapsedApps: ['flztest'] });
const apps = render.renderApps(snapshot);
const groups = render.renderGroups(snapshot);
assert.equal(typeof render.renderDiffs, 'undefined', 'renderDiffs ist entfernt; Abweichungen bleiben ueber API/Export und Matrix-Badges sichtbar.');

assert(overview.includes('Apps ohne Detailadapter'));
// Zeitstempel sprachabhaengig lesbar statt ISO-Rohwert
assert(!overview.includes('2026-07-05T12:00:00'), 'ISO-Zeitstempel darf nicht roh ausgegeben werden.');
assert(render.formatTimestamp('2026-07-05T12:00:00+00:00') !== '2026-07-05T12:00:00+00:00');
assert(render.formatTimestamp('') === '-');
// "Kein Detailadapter" ist offene Abdeckung, keine Warnung (auch in Bestands-Snapshots)
assert(!overview.includes('kein Detailadapter vorhanden'));
// Die Cluster-Tabelle gehoert nicht in den Apps-Tab (Coverage siehe Matrix-Tab);
// der Apps-Tab zeigt die kompakte Positivliste mit Aufklapp-Details und Export.
assert(!overview.includes('pm-cluster-table'));
assert(overview.includes('Abdeckungs-Cluster im Tab'));
assert(!apps.includes('pm-cluster-table'));
assert(!apps.includes('pm-app-chip'));
assert(apps.includes('pm-apps-list'));
assert(apps.includes('data-app-details='));
assert(apps.includes('data-export="apps-csv"'));
assert(apps.includes('data-export="apps-pdf"'));
assert(overview.includes('Organisationsvertrag'));
assert(overview.includes('Gültig · v1 · Definition 4'));
assert(overview.includes('Deck &lt;unklar&gt;'));
assert(!overview.includes('Deck <unklar>'));
assert(matrix.includes('Deck &lt;Test&gt;'));
assert(!matrix.includes('Deck <Test>'));
assert(matrix.includes('tabindex="0" aria-label="Berechtigungsmatrix, horizontal scrollen"'));
assert(matrix.includes('data-pm-matrix-scroll-track'));
assert(matrix.includes('data-pm-matrix-scroll-spacer'));
assert(matrix.includes('data-pm-matrix-scroll'));
// App ohne Detailabdeckung: kein Aufklapp-Schalter, X direkt in der Zeile
assert(!matrix.includes('data-app-toggle="deck"'));
assert(matrix.includes('data-app-toggle="flztest"'));
// NEW-Zeilen: schraeges Banner ueber der Ecke der Detailzelle
assert(matrix.includes('pm-cell-new'), 'NEW-Zeilen tragen die Banner-Klasse an der Detailzelle.');
assert(matrix.includes('pm-new-ribbon'), 'NEW-Zeilen rendern das schraege Ecken-Banner.');
const snapshotsView = render.renderSnapshots([
    { snapshot_id: 's1', created_at: '2026-01-01T10:00:00+00:00', compliance_status: 'green', object_count: 5, warning_count: 0 },
    { snapshot_id: 's2', created_at: '2026-01-02T10:00:00+00:00', compliance_status: 'red', object_count: 6, warning_count: 1 },
], 's2', true);
assert(snapshotsView.includes('data-baseline-id="s1"'), 'Jeder Snapshot bietet "als Baseline" an.');
assert(snapshotsView.includes('data-clear-baseline'), 'Die aktive Baseline-Zeile bietet "Baseline entfernen" an.');
// Familienansicht (Summary): jede Gruppenfamilie ist GENAU EINE aggregierte Spalte —
// die Einzelgruppen (Teams/Büros) erscheinen im Summary nicht als eigene Spalten.
assert(matrix.includes('data-group-focus="family:flzplaner_mixed"'), 'Gemischte Familien werden als eigene Spalte aggregiert.');
assert(!matrix.includes('data-group-focus="flz-MIX-A"'), 'Einzelgruppen der gemischten Familie sind im Summary nicht als Spalten sichtbar.');
assert(!matrix.includes('data-group-focus="flz-MIX-B"'));
assert(matrix.includes('data-group-focus="family:flzplaner_assistance_teams"'), 'Team-Familien werden als eigene Spalte aggregiert.');
// Abgekuerzte Gruppenköpfe tragen die Langform als Tooltip (title), nicht-abgekuerzte nicht
assert(matrix.includes('title="Filzmann Assistenzplanung · Assistenznehmer-Teams"'), 'Familien-Spaltenkopf traegt full_label als title-Tooltip.');
assert(!/data-group-focus="Betriebsrat"[^>]*title=/.test(matrix), 'Nicht abgekuerzte Gruppenköpfe bekommen keinen title.');
assert(matrix.includes('data-group-focus="family:flzplaner_eb_roles"'), 'EB-Rollen-Familien werden als eigene Spalte aggregiert.');
assert(!matrix.includes('data-group-focus="flz-ASN-Ada"'), 'Einzelgruppen der Team-Familie sind im Summary nicht als Spalten sichtbar.');
assert(!matrix.includes('data-group-focus="flz-ASN-Berta"'));
assert(!matrix.includes('data-group-focus="flz-EB-Ada"'));
// Bereichsgruppen haben keine eigenen Spalten, Rollengruppen schon
assert(!matrix.includes('data-group-focus="Bereich Nordost"'), 'Bereichsgruppen duerfen keine eigenen Spalten sein.');
assert(!matrix.includes('data-group-focus="Bereich West"'));
assert(matrix.includes('data-group-focus="Büroorganisation"'), 'Rollengruppen (Büroorganisation) bleiben Spalten.');
assert(matrix.includes('data-group-focus="Büroleitung"'));
assert(matrix.includes('data-group-focus="Einsatzbegleitung"'));
assert(matrix.includes('pm-app-section-flat'));
// Berechtigung/Detail/Art sind zu einer Spalte zusammengelegt
assert(!matrix.includes('pm-detail-col'), 'Die Detail-Spalte darf nicht mehr separat existieren.');
assert(matrix.includes('<th scope="col">Berechtigung</th><th scope="col">BR-Freigabe</th>'), 'Spalten heißen Berechtigung und BR-Freigabe.');
assert(matrix.includes('<th scope="col" class="pm-group-col">'), 'Gruppen-Spaltenköpfe tragen die Klasse für die gedrehte Darstellung (45° gegen den Uhrzeigersinn).');
assert(matrix.includes('data-group-focus="family:flzplaner_assistance_teams"'), 'Familien-Spalte im Summary.');
// groupLabel löst Schlüssel zu menschenlesbaren Labels auf (Dialog zeigt nie den Roh-Schlüssel)
assert.strictEqual(render.groupLabel(snapshot, 'family:flzplaner_assistance_teams'), 'Filzmann Assistenzplanung · Assistenznehmer-Teams', 'groupLabel liefert die Langform (full_label) für Dialoge, nicht die Spalten-Kurzform');
assert.strictEqual(render.groupLabel(snapshot, 'flz-ASN-Ada'), 'Team Ada · Assistenz');
assert.strictEqual(render.groupLabel(snapshot, 'unbekannt'), 'unbekannt');
assert(matrix.includes('App-Verfuegbarkeit</small>') || matrix.includes('App-Verfügbarkeit</small>'), 'Die Art steht jetzt in der Berechtigungs-Spalte.');
assert(matrix.includes('<strong>Deck &lt;Test&gt;</strong>'));
assert(matrix.includes('1 Berechtigung'));
assert(matrix.includes('Detailabdeckung <span class="pm-badge pm-badge-unsupported">Kein Detailadapter</span>'));
assert(matrix.includes('Detailabdeckung <span class="pm-badge pm-badge-implemented">Vollständig</span>'));
// Kern-App (mit Nextcloud ausgeliefert) ohne Detailadapter: "Nextcloud-Default" statt "Nicht unterstützt"
assert(matrix.includes('pm-badge-nextcloud-default">Nextcloud-Default</span>'));
// Coverage-Badges bleiben der Matrix vorbehalten; die Apps-Liste zeigt sie nicht mehr
assert(!apps.includes('pm-badge-nextcloud-default'), 'Apps-Ansicht zeigt keine Abdeckungs-Badges mehr.');
// Flache Sektion: genau eine Zeile, die App-Kopf UND App-Nutzung-Zellen (X) in sich traegt
const flatDeck = matrix.match(/<tbody class="pm-app-section pm-app-section-flat" data-app-section="deck">[\s\S]*?<\/tbody>/)[0];
assert.strictEqual((flatDeck.match(/<tr[\s>]/g) || []).length, 1, 'flache Sektion hat genau eine Zeile');
assert(flatDeck.includes('pm-cell-x'), 'X-Zelle direkt in der grauen Zeile');
assert(flatDeck.includes('<strong>Deck &lt;Test&gt;</strong>'), 'App-Titel in derselben Zeile');
assert(flatDeck.includes('App-Nutzung'), 'App-Nutzung als Unterzeile im Berechtigungsfeld');
assert(!flatDeck.includes('<tr>'), 'keine separate weiße Datenzeile unter der grauen Kopfzeile');
// Nextcloud-Default (Kern-App): „1 Berechtigung / App-Verfügbarkeit / App-Nutzung" entfaellt —
// das ergibt sich aus der Abdeckung; nur App-Name, ID und Badge bleiben.
const flatCore = matrix.match(/<tbody class="pm-app-section pm-app-section-flat" data-app-section="coreapp">[\s\S]*?<\/tbody>/)[0];
assert(flatCore.includes('pm-badge-nextcloud-default">Nextcloud-Default</span>'), 'Nextcloud-Default-Badge bleibt in der flachen Zeile.');
assert(!flatCore.includes('1 Berechtigung'), 'bei Nextcloud-Default wird die Berechtigungs-Anzahl nicht aufgefuehrt.');
assert(!flatCore.includes('App-Verfuegbarkeit') && !flatCore.includes('App-Verfügbarkeit'), 'bei Nextcloud-Default wird die Art nicht aufgefuehrt.');
assert(!flatCore.includes('App-Nutzung'), 'bei Nextcloud-Default wird das Detail nicht aufgefuehrt.');
assert(flatCore.includes('<strong>Kern-App</strong>') && !flatCore.includes('<code>coreapp</code>'), 'App-Name bleibt sichtbar, die Snake-case-ID entfaellt.');
assert(flatCore.includes('pm-cell-x') || flatDeck.includes('pm-cell-x'), 'Zellen bleiben sichtbar.');
// App-Nutzung steht innerhalb jeder App an erster Stelle (vor Administration/AppPermission)
const flzSection = matrix.match(/<tbody class="pm-app-section" data-app-section="flztest">[\s\S]*?<\/tbody>/)[0];
assert(flzSection.indexOf('App-Nutzung') < flzSection.indexOf('Einstellungen'), 'App-Nutzung-Zeile vor Administration-Zeile');
assert(!matrix.includes('<strong>Bedingung:</strong>'), 'die Bedingung wird nicht erneut als Text in der ersten Spalte formuliert — die Beschreibung enthaelt sie bereits');
assert(!matrix.includes('Gruppe Betriebsrat UND Eigene Person'), 'der Bedingungstext erscheint nicht doppelt im Detail');
assert(matrix.includes('core-app-config · Hoch'));
// Capability-Zeilen zeigen nur noch die fachliche Beschreibung (detail): Objektname,
// Typ·Art-Zeile und die technische Quellzeile (Wirkung · Quelle · Sicherheit) entfallen
// in der Matrixansicht (Entscheidung Simon: Wiederholung bzw. fuer Nutzer unnuetz).
assert(!flzSection.includes('flztest:AccessService'), 'keine technische Quellzeile (Erlaubt · Quelle · Hoch) in Capability-Zeilen');
assert(!flzSection.includes('permission-provider:v1 · Hoch'), 'keine Quellzeile mit Wirkung und Sicherheit in Capability-Zeilen');
assert(!flzSection.includes('pm-rule-list'), 'keine Regel-Liste mehr in Capability-Zeilen');
assert(!flzSection.includes('Bearbeiter einladen'), 'Objektname und Typ·Art-Zeile entfallen, nur die Beschreibung bleibt');
assert(!flzSection.includes('Test-Recht') && !flzSection.includes('Admin-Recht'), 'die Art (permission_type) wird nicht mehr angezeigt');
assert(flzSection.includes('Weitere BR-Mitglieder einladen'), 'die Beschreibung (detail) bleibt als einzige Zeile sichtbar');
assert(flzSection.includes('Aktive Bereiche verwalten') && flzSection.includes('Providerabdeckung'), 'alle Capability-Zeilen zeigen ihre Beschreibung');
assert(/<th scope="row" class="pm-permission-cell(?: pm-cell-new)?">\s*(?:<span class="pm-new-ribbon" aria-hidden="true"><\/span>)?\s*[^<\s][^<]*<\/th>/.test(flzSection), 'Berechtigungs-Zelle enthaelt nur noch den Beschreibungstext (ggf. plus aria-hidden NEW-Banner)');
// Familien-Aggregation im Summary: Teilbelegung bleibt als n/m sichtbar, Rohwerte im aria-label
assert(matrix.includes('X (1/2)'), 'Teilbelegte Familienzellen tragen n/m im Summary.');
assert(matrix.includes('aria-label="Assistent*innen: X (1/2). Einzelwerte: flz-ASN-Ada: X; flz-ASN-Berta: -"'));
// UND-Zellen bleiben als Wort UND lesbar (kein schmales &)
assert(matrix.includes('>UND</td>'), 'UND-Zelle rendert als volles Wort UND');
assert(!matrix.includes('>&amp;</td>'), 'kein schmales & als Zellinhalt');
assert(matrix.includes('<strong>UND</strong>'), 'Legende erklaert UND');
// Legende deckt jedes gerenderte Zellzeichen ab: X, Kreuz (Verweigert), -, k. A., ?, UND,
// Datei-Rechte, Teilbelegung n/m und gemischt
assert(matrix.includes('<strong>✗</strong>'), 'Legende erklaert das Verweigert-Zeichen');
assert(matrix.includes('n/m'), 'Legende erklaert die Teilbelegung n/m bei Familien');
assert(matrix.includes('gemischt'), 'Legende erklaert gemischte Familien-Zellen');
assert(!matrix.includes('Erlaubt/Verweigert</strong>'), 'Legende nennt nicht mehr die worthafte Alt-Darstellung');
// Policy-Zellen (Erlaubt/Verweigert) als kompakte Zeichen statt Wortueberlauf in schmalen Spalten
const policySnapshot = {
    ...snapshot,
    apps: [...snapshot.apps, { app_id: 'files_sharing', display_name: 'Dateifreigabe', version: '1.0', source: 'shipped', restricted: false, groups: [] }],
    adapter_status: [...snapshot.adapter_status, { app_id: 'files_sharing', adapter: 'SharingAdapter', status: 'SUPPORTED', confidence: 'high', warnings: [] }],
    matrix: [...snapshot.matrix, {
        object_type: 'SharingPolicy',
        app_id: 'files_sharing',
        object: 'Globale Nextcloud-Policy',
        detail: 'Gruppen-Sharing – Freigabe an Gruppen',
        permission_type: 'Sharing',
        status: 'NEW',
        source: 'nextcloud:OCP\\Share\\IManager',
        confidence: 'high',
        cells: { Betriebsrat: 'allow', 'IKT-Ausschuss': 'deny', 'flz-ASN-Ada': 'allow', 'flz-ASN-Berta': 'deny', 'flz-EB-Ada': 'allow' },
        access_rules: []
    }]
};
const policyMatrix = render.renderMatrix(policySnapshot, { app: '', group: '', groupMode: 'raw', status: '', coverage: '', text: '' });
assert(policyMatrix.includes('pm-cell-allow'), 'Policy-Zeile behaelt die allow-Farbklasse');
assert(!policyMatrix.includes('>Erlaubt<'), 'Zelle zeigt nicht das lange Wort Erlaubt');
assert(!policyMatrix.includes('>Verweigert<'), 'Zelle zeigt nicht das lange Wort Verweigert');
assert(policyMatrix.includes('>X</td>'), 'Erlaubt rendert als kompaktes X');
assert(policyMatrix.includes('>✗</td>'), 'Verweigert rendert als kompaktes Kreuz-Zeichen');
// Appsabschnittskoepfe zeigen nur den lesbaren Namen, keine Snake-case-App-ID
assert(!matrix.includes('<code>flztest</code>') && !matrix.includes('<code>coreapp</code>') && !matrix.includes('<code>deck</code>'), 'keine App-ID (code-Tag) im Abschnittskopf');
// Rohmatrix und Team-Ansicht behalten die Einzelgruppen als eigene Spalten
assert(rawMatrix.includes('data-group-focus="flz-ASN-Ada"'));
assert(rawMatrix.includes('data-group-focus="flz-ASN-Berta"'));
assert(!rawMatrix.includes('data-group-focus="family:flzplaner_assistance_teams"'), 'Rohmatrix aggregiert keine Familien.');
assert(teamMatrix.includes('Team Ada · Assistenz'));
assert(teamMatrix.includes('Rolle EB · Ada'));
assert(teamMatrix.indexOf('Team Ada · Assistenz') < teamMatrix.indexOf('Rolle EB · Ada'));
// Aufklappen wirkt nur noch auf Apps mit Detailabdeckung; flache Apps bleiben sichtbar
assert(!collapsedMatrix.includes('Test-Recht</td>'));
assert(/<small[^>]*>[^<]*App-Verfuegbarkeit[^<]*<\/small>|<small[^>]*>[^<]*App-Verfügbarkeit[^<]*<\/small>/.test(collapsedMatrix), 'flache App-Zeile bleibt sichtbar und traegt die Art in der Berechtigungs-Spalte.');
assert(apps.includes('Deck &lt;Test&gt;'));
// Detailabdeckung wird in der Apps-Liste nicht mehr ausgegeben (siehe Matrix)
assert(!apps.includes('Detailabdeckung'), 'Apps-Ansicht verzichtet auf die Detailabdeckung.');
assert(apps.includes('<dt>Quelle</dt><dd>App-Store</dd>'));
assert(apps.includes('<dt>Quelle</dt><dd>Lokal installiert</dd>'));
// Gruppenansicht zeigt Familien als aggregierte Eintraege mit aufklappbaren Rohgruppen
assert(groups.includes('<h2 title="Filzmann Assistenzplanung · Assistenznehmer-Teams">Assistent*innen</h2>'), 'Gruppenansicht: abgekuerzter Name mit Langform als title.');
assert(groups.includes('<h2>Betriebsrat</h2>'), 'Gruppenansicht: nicht abgekuerzte Namen ohne title.');
assert(groups.includes('<h2>Team Gemischt · Kombination</h2>'));
assert(groups.includes('Rohgruppen anzeigen'));
assert(groups.includes('<li>flz-ASN-Ada</li>'));
assert(groups.includes('<li>flz-ASN-Berta</li>'));
assert(!groups.includes('<h2>Team Ada · Assistenz</h2>'), 'Einzelne Teams sind in der Familienansicht keine eigenen Eintraege.');
assert(groups.includes('<dt>Bedeutung</dt><dd><span class="pm-badge pm-badge-unknown">Unklar</span></dd>'));
const mixed = render.aggregateCell(
    { 'flz-ASN-Ada': 'X', 'flz-ASN-Berta': '?' },
    { key: 'family:test', label: 'Familie', type: 'family', groups: ['flz-ASN-Ada', 'flz-ASN-Berta'], count: 2 }
);
assert.deepStrictEqual(mixed, {
    value: 'gemischt (2/2)',
    className: 'mixed',
    title: 'flz-ASN-Ada: X; flz-ASN-Berta: ?'
});

assert.deepStrictEqual(
    render.matrixSections(snapshot, { app: 'Deck <Test>', status: '', text: '' }).map((section) => section.appId),
    ['deck']
);
assert.strictEqual(render.adapterCoverage(snapshot, 'deck'), 'UNSUPPORTED');
// Vollständiger Provider (SUPPORTED) bedeutet vollständige Detailabdeckung
assert.strictEqual(render.adapterCoverage(snapshot, 'flztest'), 'IMPLEMENTED');
assert.deepStrictEqual(render.matrixSections(snapshot, { app: '', status: '', coverage: 'IMPLEMENTED', text: '' }).map((section) => section.appId), ['flztest']);
assert.deepStrictEqual(render.matrixSections(snapshot, { app: '', status: '', coverage: 'PARTIAL', text: '' }), []);
assert.strictEqual(render.matrixSections(snapshot, { app: '', status: '', coverage: '', text: 'IKT-Ausschuss' }).length, 1);

function scrollNode(scrollWidth, clientWidth) {
    const listeners = new Map();
    return {
        scrollWidth,
        clientWidth,
        scrollLeft: 0,
        style: {},
        hidden: false,
        addEventListener(type, listener) {
            listeners.set(type, listener);
        },
        removeEventListener(type) {
            listeners.delete(type);
        },
        emit(type) {
            listeners.get(type)?.();
        },
        listenerCount() {
            return listeners.size;
        }
    };
}

const tableWrap = scrollNode(1200, 600);
const scrollTrack = scrollNode(0, 600);
const scrollSpacer = { style: {} };
scrollTrack.querySelector = (selector) => selector === '[data-pm-matrix-scroll-spacer]' ? scrollSpacer : null;
const scrollRoot = {
    querySelector(selector) {
        if (selector === '[data-pm-matrix-scroll]') return tableWrap;
        if (selector === '[data-pm-matrix-scroll-track]') return scrollTrack;
        return null;
    }
};

render.bindMatrixScrollTrack(scrollRoot);
assert.strictEqual(scrollTrack.hidden, false);
assert.strictEqual(scrollSpacer.style.width, '1200px');
tableWrap.scrollLeft = 240;
tableWrap.emit('scroll');
assert.strictEqual(scrollTrack.scrollLeft, 240);
scrollTrack.scrollLeft = 80;
scrollTrack.emit('scroll');
assert.strictEqual(tableWrap.scrollLeft, 80);
render.bindMatrixScrollTrack(scrollRoot);
assert.strictEqual(tableWrap.listenerCount(), 1);
assert.strictEqual(scrollTrack.listenerCount(), 1);

// Sticky-Header: Kopfzellen werden beim vertikalen App-Root-Scroll per Transform
// verschoben, geklemmt auf den Tabellenboden; Rebind und Cleanupraeumen sauber auf.
function domNode(rect, height) {
    const listeners = new Map();
    return {
        rect,
        offsetHeight: height,
        style: {},
        classList: {
            pinned: false,
            add() { this.pinned = true; },
            remove() { this.pinned = false; }
        },
        getBoundingClientRect() { return this.rect; },
        addEventListener(type, listener) { listeners.set(type, listener); },
        removeEventListener(type) { listeners.delete(type); },
        emit(type) { listeners.get(type)?.(); },
        listenerCount() { return listeners.size; }
    };
}

function stickyRoot(appRect, wrapRect, headerHeight) {
    const appRoot = domNode(appRect, 0);
    const wrap = domNode(wrapRect, 0);
    const cells = [domNode({}, headerHeight), domNode({}, headerHeight), domNode({}, headerHeight)];
    const thead = { offsetHeight: headerHeight, querySelectorAll: () => cells };
    const table = {
        classList: { pinned: false, add() { this.pinned = true; }, remove() { this.pinned = false; } },
        querySelector: (selector) => selector === 'thead' ? thead : null
    };
    const root = {
        querySelector(selector) {
            if (selector === '[data-pm-matrix-scroll]') return wrap;
            if (selector === '#pm-matrix-table') return table;
            return null;
        },
        closest: () => appRoot
    };
    return { root, appRoot, wrap, cells, table };
}

// Tabelle oben bereits weggescrollt, reicht aber unten noch sichtbar: Header klebt am App-Root-Top
{
    const { root, appRoot, cells, table } = stickyRoot(
        { top: 0, bottom: 800 },
        { top: -200, bottom: 1000, left: 0, width: 600 },
        40
    );
    render.bindStickyMatrixHeader(root);
    assert.strictEqual(cells[0].style.transform, 'translateY(200px)', 'header should be pinned to the app-root top');
    assert.strictEqual(table.classList.pinned, true, 'pinned class marks the fixed header');
    appRoot.emit('scroll');
    assert.strictEqual(cells[0].style.transform, 'translateY(200px)', 'scroll listener keeps the header pinned');
}

// Tabellenkopf noch sichtbar: keine Verschiebung
{
    const { root, cells, table } = stickyRoot(
        { top: 0, bottom: 800 },
        { top: 100, bottom: 1000, left: 0, width: 600 },
        40
    );
    render.bindStickyMatrixHeader(root);
    assert.strictEqual(cells[0].style.transform, '', 'no pinning while the table top is still visible');
    assert.strictEqual(table.classList.pinned, false);
}

// Klemmung auf den Tabellenboden: Header-Bottom endet mit Tabellen-Bottom
{
    const { root, cells } = stickyRoot(
        { top: 0, bottom: 800 },
        { top: -500, bottom: 30, left: 0, width: 600 },
        40
    );
    render.bindStickyMatrixHeader(root);
    // desiredTop = min(max(0, -500), 30 - 40) = -10; dy = -10 - (-500) = 490
    assert.strictEqual(cells[0].style.transform, 'translateY(490px)', 'header bottom clamps to the table bottom');
}

// Gepinnte Kopfzeile umfasst die volle gedrehte Überschrift (padding-top des Wraps
// zählt zur effektiven Header-Höhe), sonst scrollt Content unter den Headern durch
{
    const { root, wrap, cells } = stickyRoot(
        { top: 0, bottom: 800 },
        { top: -500, bottom: 30, left: 0, width: 600 },
        48
    );
    wrap.style.paddingTop = '94px';
    render.bindStickyMatrixHeader(root);
    // effektive Höhe = 48 + 94 = 142; desiredTop = min(max(0, -500), 30 - 142) = -112; dy = -112 + 500 = 388
    assert.strictEqual(cells[0].style.transform, 'translateY(388px)', 'Klemmung nutzt die effektive Header-Höhe inkl. gedrehter Überschriften');
}

// Rebind verdoppelt keine Listener; Cleanup entfernt Listener und Transform
{
    const { root, appRoot, cells, table } = stickyRoot(
        { top: 0, bottom: 800 },
        { top: -200, bottom: 1000, left: 0, width: 600 },
        40
    );
    const cleanup = render.bindStickyMatrixHeader(root);
    render.bindStickyMatrixHeader(root);
    assert.strictEqual(appRoot.listenerCount(), 1, 'rebind must not duplicate listeners');
    assert.strictEqual(cells[0].style.transform, 'translateY(200px)');
    cleanup();
    assert.strictEqual(appRoot.listenerCount(), 0, 'cleanup removes listeners');
    assert.strictEqual(cells[0].style.transform, '', 'cleanup clears transforms');
    assert.strictEqual(table.classList.pinned, false, 'cleanup removes the pinned class');
}

// --- Erststart: BR-Gruppen ---
const setupState = {
    configured: false,
    groups: ['Betriebsrat', 'BR-Mitglieder', 'BR-Vorsitzende'],
    roles: {
        member: {
            group_id: null,
            source: 'none',
            candidates: [
                { group_id: 'BR-Mitglieder', detected_via: 'organization' },
                { group_id: 'Betriebsrat', detected_via: 'name-match' }
            ]
        },
        chair: { group_id: null, source: 'none', candidates: [{ group_id: 'BR-Vorsitzende', detected_via: 'name-match' }] },
        deputy: { group_id: '', source: 'none', candidates: [] }
    }
};
const setupHtml = render.renderSetup(setupState);
assert.ok(setupHtml.includes('id="pm-setup-form"'), 'setup form is rendered');
assert.ok(setupHtml.includes('data-setup-role="member"'), 'member select exists');
assert.ok(setupHtml.includes('data-setup-role="chair"'), 'chair select exists');
assert.ok(setupHtml.includes('data-setup-role="deputy"'), 'deputy select exists');
const memberSelect = setupHtml.match(/<select name="member"[^>]*>([\s\S]*?)<\/select>/);
assert.ok(memberSelect, 'member select found');
assert.ok(memberSelect[0].includes('required'), 'member select is required');
assert.ok(memberSelect[1].includes('<option value="BR-Mitglieder" selected>'), 'detected member candidate is preselected');
assert.ok(memberSelect[1].includes('<option value="Betriebsrat"'), 'existing groups are selectable');
assert.ok(setupHtml.includes('data-setup-save'), 'save button exists');
assert.ok(setupHtml.includes('Organisationsvertrag'), 'organization detection hint is shown');
assert.ok(setupHtml.includes('Namensabgleich'), 'name-match detection hint is shown');
assert.ok(setupHtml.includes('noch nicht festgelegt'), 'unresolved source hint is shown');

const configuredSetup = render.renderSetup({
    configured: true,
    groups: ['BR-Mitglieder'],
    roles: {
        member: { group_id: 'BR-Mitglieder', source: 'app-config', candidates: [] },
        chair: { group_id: '', source: 'none', candidates: [] },
        deputy: { group_id: '', source: 'none', candidates: [] }
    }
});
assert.ok(configuredSetup.includes('app-lokal festgelegt'), 'app-config source hint is shown');
assert.ok(configuredSetup.includes('<option value="BR-Mitglieder" selected>'), 'configured member group stays selected');
const chairSelect = configuredSetup.match(/<select name="chair"[^>]*>([\s\S]*?)<\/select>/);
assert.ok(chairSelect[1].includes('<option value="">—</option>'), 'optional roles offer an empty choice');
assert.ok(!chairSelect[0].includes('required'), 'optional roles are not required');

assert.ok(render.renderSetup(null).includes('Kein Erststart-Stand'), 'missing setup state renders a German empty state');

// Fehlende Gruppen werden als Neuanlage-Vorschlag angeboten; die Abschluss-Meldung
// enthaelt einen Link zum Adminbereich.
const missingSetup = render.renderSetup({
    configured: false,
    app_configured: false,
    groups: ['BR-Mitglieder'],
    roles: {
        member: { group_id: null, source: 'none', candidates: [{ group_id: 'BR-Mitglieder', detected_via: 'organization' }] },
        chair: { group_id: null, source: 'none', candidates: [{ group_id: 'BR-Vorsitzende', detected_via: 'organization' }] },
        deputy: { group_id: null, source: 'none', candidates: [{ group_id: 'BR-Stellvertreter', detected_via: 'organization' }] }
    }
});
const chairMissing = missingSetup.match(/<select name="chair"[^>]*>([\s\S]*?)<\/select>/);
assert.ok(chairMissing[1].includes('<option value="new:BR-Vorsitzende" selected>'), 'missing candidate is offered as new:<name> and preselected');
assert.ok(chairMissing[1].includes('neu anlegen'), 'new:<name> option is labelled as creation');
assert.ok(missingSetup.includes('Die Ersteinrichtung ist noch nicht abgeschlossen.'), 'incomplete-setup notice is shown');
assert.ok(missingSetup.includes('href="/settings/admin/flz_permission_matrix"'), 'incomplete-setup notice links to the admin area');
const doneSetup = render.renderSetup({
    configured: true,
    app_configured: true,
    groups: ['BR-Mitglieder'],
    roles: {
        member: { group_id: 'BR-Mitglieder', source: 'app-config', candidates: [] },
        chair: { group_id: '', source: 'none', candidates: [] },
        deputy: { group_id: '', source: 'none', candidates: [] }
    }
});
assert.ok(!doneSetup.includes('Die Ersteinrichtung ist noch nicht abgeschlossen.'), 'no incomplete notice once setup is done');

// Status-Badge NOT_APPROVED: Der Grund (kritisch vs. geaendert) wird NICHT angezeigt —
// fuer den BR-Switch zaehlen NOT_APPROVED und CHANGED gleich. Das Badge ist ein
// einfaches Status-Badge ohne Blocker-Tooltip und ohne extra-tabindex.
const blockedSnapshot = {
    apps: [{ app_id: 'flztest', display_name: 'Flztest' }],
    adapter_status: [{ app_id: 'flztest', adapter: 'PermissionProviderAdapter', status: 'SUPPORTED', confidence: 'high', warnings: [] }],
    groups: ['Betriebsrat'],
    group_catalog: [{ key: 'Betriebsrat', label: 'Betriebsrat', type: 'group', groups: ['Betriebsrat'], count: 1 }],
    matrix: [{
        object_type: 'AppPermission',
        app_id: 'flztest',
        object: 'flztest',
        detail: 'Providerabdeckung',
        permission_type: 'Test-Recht',
        status: 'NOT_APPROVED',
        source: 'permission-provider:v1',
        confidence: 'high',
        cells: { Betriebsrat: 'X' },
        warnings: ['Nicht in der Baseline-Positivliste.'],
        access_rules: [{
            permission: 'flztest.use', effect: 'allow', scope: 'app:flztest',
            condition: { operator: 'group', group_id: 'Betriebsrat' },
            condition_text: 'Gruppe Betriebsrat', condition_text_residual: '', source: 'permission-provider:v1', confidence: 'high'
        }]
    }],
    summary: {},
    metadata: {}
};
const blockedMatrix = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' });
assert.ok(blockedMatrix.includes('pm-badge-not_approved">Nicht freigegeben</span>'), 'NOT_APPROVED-Badge muss als einfaches Status-Badge gerendert werden.');
assert.ok(!blockedMatrix.includes('title="Nicht in der Baseline-Positivliste.'), 'Kein Blocker-Tooltip mehr am NOT_APPROVED-Badge.');
assert.ok(!blockedMatrix.includes('Freigabe: Verwaltung öffnen'), 'Kein Freigabeweg-Hinweis mehr im Badge.');
assert.ok(!/class="pm-badge pm-badge-not_approved"[^>]*title=/.test(blockedMatrix), 'Das NOT_APPROVED-Badge traegt kein title-Attribut mehr.');
// App-Titelzeile (aufklappbar) ueber alle Spalten: CSS macht sie sticky left (Appname sichtbar)
assert.ok(blockedMatrix.includes('pm-app-heading'), 'App-Titelzeile muss vorhanden sein.');

// BR-Freigabe: mit canApprove wird die Status-Spalte zum Switch (role="switch",
// aria-checked), die Zelle wird rot (aus) bzw. grün (an); ohne canApprove bleibt es ein Badge.
const approvableMatrix = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { canApprove: true });
assert.ok(approvableMatrix.includes('role="switch"'), 'Mit canApprove rendert die Status-Spalte einen Switch.');
assert.ok(approvableMatrix.includes('data-row-approval="'), 'Mit canApprove trägt der Switch data-row-approval.');
assert.ok(approvableMatrix.includes('aria-checked="false"'), 'Nicht freigegebene Zeile rendert aria-checked="false".');
assert.ok(approvableMatrix.includes('pm-switch pm-switch-off'), 'Aus-Switch trägt pm-switch-off.');
assert.ok(approvableMatrix.includes('class="pm-status-cell pm-freigabe-off"'), 'Zelle ist bei nicht freigegeben rot (pm-freigabe-off).');
const plainMatrix = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { canApprove: false });
assert.ok(!plainMatrix.includes('data-row-approval='), 'Ohne canApprove darf kein Freigabe-Schalter gerendert werden.');
assert.ok(!plainMatrix.includes('pm-freigabe-off') && !plainMatrix.includes('pm-freigabe-on'), 'Ohne canApprove keine rot/grün-Zelle.');

// BR-Freigabe an: Switch an + Zelle grün
const approvedSnapshot = JSON.parse(JSON.stringify(blockedSnapshot));
approvedSnapshot.matrix[0].status = 'APPROVED';
const approvedMatrix = render.renderMatrix(approvedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { canApprove: true });
assert.ok(approvedMatrix.includes('aria-checked="true"') && approvedMatrix.includes('pm-switch-on'), 'Freigegebene Zeile rendert Switch an.');
assert.ok(approvedMatrix.includes('class="pm-status-cell pm-freigabe-on"'), 'Zelle ist bei freigegeben grün (pm-freigabe-on).');

// Getrennte Notizen: BR sieht DPO-Notiz per Info-Icon, DPO sieht BR-Notiz per Info-Icon;
// eigener Editor-Button je Seite.
blockedSnapshot.matrix[0].row_key = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const noteRowKey = blockedSnapshot.matrix[0].row_key;
const brView = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { canApprove: true, cellNotes: { [noteRowKey]: { note: 'DPO-Hinweis', updated_by: 'dpo', updated_at: '2026-12-29 10:00:00' } }, brNotes: {} });
assert.ok(brView.includes('data-note-info="dpo"'), 'BR sieht bei vorhandener DPO-Notiz ein Info-Icon.');
assert.ok(brView.includes('data-br-note="'), 'BR hat einen Editor-Button für den eigenen Klärungsvermerk.');
assert.ok(!brView.includes('data-cell-note="'), 'BR sieht nicht den DPO-Notiz-Editor.');
const dpoView = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { canManage: true, cellNotes: {}, brNotes: { [noteRowKey]: { note: 'Klärungsbedarf', updated_by: 'br', updated_at: '2026-12-29 10:00:00' } } });
assert.ok(dpoView.includes('data-note-info="br"'), 'DPO sieht bei vorhandener BR-Notiz ein Info-Icon.');
assert.ok(dpoView.includes('data-cell-note="'), 'DPO hat den eigenen Notiz-Editor.');
assert.ok(!dpoView.includes('data-br-note="'), 'DPO sieht nicht den BR-Notiz-Editor.');
const noNoteView = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { canApprove: true, cellNotes: {}, brNotes: {} });
assert.ok(!noNoteView.includes('data-note-info='), 'Ohne Notiz der Gegenseite kein Info-Icon.');

// Änderungs-Icon pro Zelle nur wenn Änderungen seit letzter Freigabe vorliegen
const changeRowKey = blockedSnapshot.matrix[0].row_key || '';
const withChanges = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { rowChanges: { [changeRowKey]: [{ row_key: changeRowKey, group_key: 'Betriebsrat', action: 'grant', before_value: '-', after_value: 'X', actor: 'dpo', created_at: '2026-12-29 12:00:00' }] } });
assert.ok(withChanges.includes('data-cell-change="' + changeRowKey + '"'), 'Zelle mit Änderung seit Freigabe trägt das Änderungs-Icon.');
assert.ok(withChanges.includes('data-cell-change-group="Betriebsrat"'), 'Änderungs-Icon ist der Gruppe zugeordnet.');
const withoutChanges = render.renderMatrix(blockedSnapshot, { app: '', group: '', groupMode: 'summary', status: '', coverage: '', text: '' }, { rowChanges: {} });
assert.ok(!withoutChanges.includes('data-cell-change='), 'Ohne Änderungen kein Änderungs-Icon.');

// Kurzform der Änderungsinfo: „entzogen am 29.12.26 durch dpo“ statt rohem Vorher/Nachher-JSON
assert.strictEqual(render.changeInfo({ action: 'revoke', actor: 'dpo', created_at: '2026-12-29 12:00:00' }), 'entzogen am 29.12.26 durch dpo', 'Kurzform entzogen mit dd.mm.jj-Datum.');
assert.strictEqual(render.changeInfo({ action: 'grant', actor: 'dpo', created_at: '2026-01-05 08:30:00' }), 'gewährt am 05.01.26 durch dpo', 'Kurzform gewährt mit dd.mm.jj-Datum.');
const changesHtml = render.renderChanges([{ row_key: 'k', group_key: 'IT', object: 'Aktivität', object_type: 'App', app_id: 'activity', action: 'revoke', before_value: '[\"admin\"]', after_value: '[]', actor: 'dpo', created_at: '2026-12-29 12:00:00' }]);
assert.ok(changesHtml.includes('entzogen am 29.12.26 durch dpo'), 'Änderungsliste zeigt die Kurzform.');
assert.ok(!changesHtml.includes('before_value') && !changesHtml.includes('[\"admin\"]'), 'Änderungsliste zeigt keine rohen Vorher/Nachher-JSON-Werte mehr.');

console.log('Permission Matrix render smoke test passed.');
