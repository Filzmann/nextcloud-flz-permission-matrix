const assert = require('assert');
const vm = require('vm');
const { readFileSync } = require('fs');
const { join } = require('path');

const element = () => ({
    children: [], dataset: {}, disabled: false, hidden: false, checked: false, textContent: '', className: '', attributes: {}, listeners: {},
    addEventListener(type, callback) { (this.listeners[type] = this.listeners[type] || []).push(callback); },
    setAttribute(name, value) { this.attributes[name] = String(value); },
    getAttribute(name) { return name in this.attributes ? this.attributes[name] : null; },
});
const byId = {
    'pm-demo-status': element(),
    'pm-demo-notice': element(),
    'pm-demo-confirm': element(),
    'pm-demo-install': element(),
    'pm-demo-cleanup-confirm': element(),
    'pm-demo-cleanup': element(),
};
byId['pm-demo-install'].disabled = true;
byId['pm-demo-cleanup'].disabled = true;
const document = {
    getElementById: id => byId[id] || null,
    addEventListener(type, callback) { if (type === 'DOMContentLoaded') callback(); },
};
const calls = [];
let failNext = false;
const api = {
    async demoInstall() { calls.push(['install']); if (failNext) { failNext = false; throw new Error('HTTP 500'); } return { result: { packId: 'flz_permission_matrix-demo', deletedUsers: 0 } }; },
    async demoCleanup() { calls.push(['cleanup']); if (failNext) { failNext = false; throw new Error('HTTP 500'); } return { result: { packId: 'flz_permission_matrix-demo', deletedUsers: 2, deletedGroups: 1 } }; },
};
const context = {
    window: { PermissionMatrix: { api }, t: (_app, text) => text }, document, URLSearchParams, FormData, JSON, Promise, Error, String, Object, setImmediate,
};
const filename = join(__dirname, '..', '..', 'js', 'admin.js');
vm.runInNewContext(readFileSync(filename, 'utf8'), context, { filename });

const fire = async (el, type, event = {}) => { for (const callback of el.listeners[type] || []) await callback(event); };

(async () => {
    await new Promise(resolve => setImmediate(resolve));

    // Ohne bestätigt-Checkbox bleiben die Buttons deaktiviert.
    assert.strictEqual(byId['pm-demo-install'].disabled, true);
    assert.strictEqual(byId['pm-demo-cleanup'].disabled, true);
    await fire(byId['pm-demo-install'], 'click');
    assert.deepStrictEqual(calls, []);

    // Checkbox aktiviert den Button; Klick ruft die API mit confirmed auf.
    byId['pm-demo-confirm'].checked = true;
    await fire(byId['pm-demo-confirm'], 'change');
    assert.strictEqual(byId['pm-demo-install'].disabled, false);
    await fire(byId['pm-demo-install'], 'click');
    assert.deepStrictEqual(calls, [['install']]);
    assert.strictEqual(byId['pm-demo-confirm'].checked, false, 'Die Bestätigung muss nach der Aktion zurückgesetzt werden.');
    assert.strictEqual(byId['pm-demo-install'].disabled, true);
    assert.match(byId['pm-demo-status'].textContent, /aktiv/);
    assert.match(byId['pm-demo-notice'].textContent, /angelegt|aktiv/);
    assert.strictEqual(byId['pm-demo-notice'].hidden, false);

    // Cleanup-Pfad inkl. Fehlerbehandlung.
    byId['pm-demo-cleanup-confirm'].checked = true;
    await fire(byId['pm-demo-cleanup-confirm'], 'change');
    assert.strictEqual(byId['pm-demo-cleanup'].disabled, false);
    failNext = true;
    await fire(byId['pm-demo-cleanup'], 'click');
    assert.deepStrictEqual(calls, [['install'], ['cleanup']]);
    assert.match(byId['pm-demo-notice'].textContent, /HTTP 500/);
    assert.match(byId['pm-demo-notice'].className, /error/);
    assert.strictEqual(byId['pm-demo-cleanup'].disabled, false, 'Bei Fehler muss der Button wieder bedienbar sein.');

    failNext = true; // nächster Aufruf scheitert nicht, daher Erfolgspfad danach
    failNext = false;
    await fire(byId['pm-demo-cleanup'], 'click');
    assert.match(byId['pm-demo-status'].textContent, /nicht aktiv/);
    assert.match(byId['pm-demo-notice'].textContent, /entfernt/);

    console.log('Permission Matrix admin demo section smoke test passed.');
})().catch(error => { console.error(error); process.exit(1); });
