const assert = require('assert');
const vm = require('vm');
const { readFileSync, readdirSync } = require('fs');
const { join } = require('path');

const rootPath = join(__dirname, '..', '..');
const context = {
    window: {},
    document: {
        documentElement: { dataset: {}, lang: 'de-DE' },
        getElementById(id) {
            const found = this.head.children.find((child) => child.id === id);
            if (found) return found;
            return id === 'smoke-notice' ? this._notice ?? null : null;
        },
        createElement: () => ({ id: '', textContent: '', children: [], append(child) { this.children.push(child); } }),
        querySelectorAll: () => [],
        addEventListener: () => {},
        head: { children: [], appendChild(child) { this.children.push(child); } },
    },
    OC: { generateUrl: (path) => `/index.php${path}`, requestToken: 'smoke-token' },
    encodeURIComponent, JSON, String, Intl, Date, Number, Promise, Error,
};

// komplette Browser-Bundle-Dateiliste (flz_shared Browser-Paket, Version siehe Vendor-Lock)
const bundleFiles = ['api-client.js', 'app-shell.js', 'components.js', 'model.js', 'repository.js', 'ui.js', 'overlay.js', 'l10n.js', 'pdfjs-loader.js', 'tabs.js'];
assert.deepStrictEqual(
    readdirSync(join(rootPath, 'js', 'shared')).sort(),
    ['LICENSE', 'flz-shared.lock.json', ...bundleFiles].sort(),
    'Das Browser-Bundle muss exakt die erwartete Dateiliste enthalten.'
);
const lock = JSON.parse(readFileSync(join(rootPath, 'js', 'shared', 'flz-shared.lock.json'), 'utf8'));
// Kanonische Quelle fuer Name, Version und Digest des Browser-Pakets ist der gebündelte Vendor-Lock.
const vendorLock = JSON.parse(readFileSync(join(rootPath, 'vendor', 'flz-shared', 'flz-shared.lock.json'), 'utf8'));
assert.strictEqual(lock.packages.browser.name, vendorLock.packages.browser.name, 'Browser-Paketname muss mit dem Vendor-Lock uebereinstimmen.');
assert.strictEqual(lock.packages.browser.version, vendorLock.packages.browser.version, 'Browser-Paketversion muss mit dem Vendor-Lock uebereinstimmen.');
assert.strictEqual(lock.packages.browser.sha256, vendorLock.packages.browser.sha256, 'Browser-Quelldigest muss mit dem Vendor-Lock uebereinstimmen.');
assert.strictEqual(lock.browser_global, 'window.OCA.FlzPermissionMatrix.Shared');

for (const file of bundleFiles) {
    const path = join(rootPath, 'js', 'shared', file);
    vm.runInNewContext(readFileSync(path, 'utf8'), context, { filename: path });
}

const shared = context.window.OCA?.FlzPermissionMatrix?.Shared;
assert.ok(shared?.api?.ApiClient, 'ApiClient fehlt im Bundle.');
assert.ok(shared?.models?.Model, 'Model fehlt im Bundle.');
assert.ok(shared?.repositories?.Repository, 'Repository fehlt im Bundle.');
assert.ok(shared?.ui?.Notice, 'Notice fehlt im Bundle.');
assert.ok(shared?.ui?.esc, 'esc fehlt im Bundle.');
assert.ok(shared?.ui?.Tabs, 'Tabs fehlt im Bundle (0.4.0).');
assert.ok(shared?.l10n?.t, 'l10n fehlt im Bundle.');
assert.ok(shared?.pdfjs?.load, 'pdfjs-Loader fehlt im Bundle.');
assert.ok(shared?.ui?.Overlay && shared?.ui?.AdminAccessOverlay, 'Overlay-Primitives fehlen im Bundle.');
assert.ok(shared?.appShell?.css?.includes('.flz-app-shell{') && shared?.appShell?.css?.includes('.flz-tabs{'), 'appShell (App-Shell-/Tab-Basis-CSS) fehlt im Bundle (0.6.0).');
assert.ok(context.document.getElementById('flz-shared-app-shell-styles'), 'app-shell.js injiziert seine Basis-CSS beim Laden.');
for (const token of ['.flz-table-wrap{', '.flz-table{', '.flz-details', '.flz-buttonset{', '.flz-box{']) {
    assert.ok(shared?.components?.css?.includes(token), `components (Komponenten-Basis-CSS) fehlt im Bundle (0.6.0): ${token}`);
}
assert.ok(context.document.getElementById('flz-shared-components-styles'), 'components.js injiziert seine Basis-CSS beim Laden.');
assert.ok(!('LocalBase' in context.window), 'Das Bundle erzeugt weiterhin window.LocalBase.');

(async () => {
    const requests = [];
    context.window.fetch = async (url, options = {}) => {
        requests.push([url, options]);
        return { ok: true, status: 200, text: async () => JSON.stringify({ ok: true }) };
    };
    const client = new shared.api.ApiClient({ appId: 'flz_permission_matrix' });
    await client.request('/api/state');
    assert.strictEqual(requests[0][0], '/index.php/apps/flz_permission_matrix/api/state');
    assert.strictEqual(requests[0][1].headers.requesttoken, 'smoke-token');

    class Entry extends shared.models.Model {
        constructor(data) { super(); this.data = data; }
        toArray() { return { ...this.data }; }
    }
    assert.strictEqual(JSON.stringify(Entry.get({ id: 1 }).to_array()), JSON.stringify({ id: 1 }));
    assert.strictEqual(Entry.get_all([{ id: 1 }, null, { id: 2 }]).length, 2);
    assert.strictEqual(Entry.get(null), null);
    assert.throws(() => Entry.get({}).save(), /gespeichert/);

    const repoCalls = [];
    const repo = new shared.repositories.Repository({
        request: async (path, options = {}) => { repoCalls.push([path, options]); return { ok: true }; },
    });
    await repo.request('/api/x');
    await repo.post('/api/y', { a: 1 });
    assert.strictEqual(repo.encode('a b'), 'a%20b');
    assert.strictEqual(JSON.stringify(repoCalls), JSON.stringify([
        ['/api/x', {}],
        ['/api/y', { method: 'POST', body: JSON.stringify({ a: 1 }) }],
    ]));

    const noticeElement = { className: '', hidden: true, textContent: '' };
    context.document._notice = noticeElement;
    const notice = new shared.ui.Notice('smoke-notice', { baseClass: 'smoke-notice', typeClassPrefix: 'smoke-notice--' });
    notice.success('Bereit');
    assert.strictEqual(noticeElement.textContent, 'Bereit');
    assert.strictEqual(noticeElement.hidden, false);
    assert.strictEqual(noticeElement.className, 'smoke-notice smoke-notice--success');
    notice.clear();
    assert.strictEqual(noticeElement.hidden, true);

    shared.ui.injectOverlayStyles();
    shared.ui.injectOverlayStyles();
    assert.strictEqual(context.document.head.children.filter((child) => child.id === 'flz-shared-overlay-styles').length, 1, 'Overlay-Styles werden genau einmal injiziert.');

    // esc() aus shared.ui: identisches Escaping wie die bisherige lokale Kopie
    assert.strictEqual(shared.ui.esc('<a href="x">&\''), '&lt;a href=&quot;x&quot;&gt;&amp;&#039;');
    assert.strictEqual(shared.ui.esc(null), '');

    // Tabs (0.4.0): ARIA-Tablist-Vertrag an kleinem Fake-DOM
    const makeTab = (name, panelId, selected) => ({
        dataset: { tab: name },
        attributes: { 'aria-controls': panelId, 'aria-selected': selected ? 'true' : 'false', tabindex: selected ? '0' : '-1' },
        listeners: {},
        focused: false,
        setAttribute(n, v) { this.attributes[n] = String(v); },
        getAttribute(n) { return n in this.attributes ? this.attributes[n] : null; },
        addEventListener(t, cb) { (this.listeners[t] = this.listeners[t] || []).push(cb); },
        focus() { this.focused = true; },
        click() { (this.listeners.click || []).forEach((cb) => cb({ target: this })); },
        keydown(key) { (this.listeners.keydown || []).forEach((cb) => cb({ key, target: this, preventDefault() {} })); },
    });
    const panels = { 'pm-view-a': { hidden: false }, 'pm-view-b': { hidden: true } };
    const tabA = makeTab('a', 'pm-view-a', true);
    const tabB = makeTab('b', 'pm-view-b', false);
    const fakeRoot = {
        querySelectorAll: (selector) => (selector === '.pm-tabs [role="tab"]' ? [tabA, tabB] : []),
        getElementById: (id) => panels[id] || null,
    };
    const tabList = new shared.ui.Tabs({ root: fakeRoot, tablistSelector: '.pm-tabs' });
    assert.strictEqual(tabList.tabs.length, 2, 'Tabs bindet genau die Tabs der Tablist.');
    assert.strictEqual(tabA.getAttribute('aria-selected'), 'true', 'Initial selektierter Tab bleibt selektiert.');
    tabB.click();
    assert.strictEqual(tabB.getAttribute('aria-selected'), 'true');
    assert.strictEqual(tabA.getAttribute('aria-selected'), 'false');
    assert.strictEqual(tabB.getAttribute('tabindex'), '0');
    assert.strictEqual(tabA.getAttribute('tabindex'), '-1');
    assert.strictEqual(panels['pm-view-b'].hidden, false);
    assert.strictEqual(panels['pm-view-a'].hidden, true);
    tabB.keydown('ArrowRight');
    assert.strictEqual(tabA.getAttribute('aria-selected'), 'true', 'ArrowRight wechselt zum naechsten Tab.');
    assert.strictEqual(tabA.focused, true, 'Pfeiltaste fokussiert den Ziel-Tab.');
    assert.strictEqual(panels['pm-view-a'].hidden, false);
    tabA.keydown('End');
    assert.strictEqual(tabB.getAttribute('aria-selected'), 'true', 'End springt zum letzten Tab.');
    tabB.keydown('ArrowLeft');
    assert.strictEqual(tabA.getAttribute('aria-selected'), 'true', 'ArrowLeft wechselt zum vorherigen Tab.');

    // Deaktivierte Tabs (Erststart-Gate) duerfen weder per Klick noch per Tastatur
    // aktiviert oder fokussiert werden; die Navigation springt sie ueber.
    const tabD = makeTab('d', 'pm-view-d', false);
    const tabE = makeTab('e', 'pm-view-e', false);
    tabE.disabled = true;
    const panels2 = { 'pm-view-d': { hidden: true }, 'pm-view-e': { hidden: true } };
    const fakeRoot2 = {
        querySelectorAll: (selector) => (selector === '.pm-tabs [role="tab"]' ? [tabD, tabE] : []),
        getElementById: (id) => panels2[id] || null,
    };
    const tabList2 = new shared.ui.Tabs({ root: fakeRoot2, tablistSelector: '.pm-tabs' });
    tabE.click();
    assert.strictEqual(tabE.getAttribute('aria-selected'), 'false', 'Deaktivierter Tab reagiert nicht auf Klick.');
    assert.strictEqual(panels2['pm-view-e'].hidden, true, 'Deaktivierter Tab schaltet sein Panel nicht frei.');
    tabList2.activate(tabE, true);
    assert.strictEqual(tabE.getAttribute('aria-selected'), 'false', 'activate() ignoriert deaktivierte Tabs.');
    assert.strictEqual(tabE.focused, false, 'Deaktivierter Tab wird nicht fokussiert.');
    tabD.keydown('ArrowRight');
    assert.strictEqual(tabD.getAttribute('aria-selected'), 'true', 'ArrowRight ueberspringt den deaktivierten Tab und wrappt zum ersten.');
    assert.strictEqual(tabD.focused, true, 'Fokus landet auf dem naechsten aktivierten Tab.');
    tabD.keydown('ArrowLeft');
    assert.strictEqual(tabD.getAttribute('aria-selected'), 'true', 'ArrowLeft ueberspringt den deaktivierten Tab rueckwaerts.');

    console.log('Permission Matrix shared bundle runtime smoke passed.');
})().catch((error) => { console.error(error); process.exit(1); });
