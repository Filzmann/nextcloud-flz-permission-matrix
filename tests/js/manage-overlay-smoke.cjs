const assert = require('assert');
const vm = require('vm');
const { readFileSync } = require('fs');
const { join } = require('path');

// Verwaltungs-Overlay (DP-10): Tastatur-/Fokus-Vertrag und Aktions-Weiterleitung.
// Beweist: Overlay öffnet/schließt per Trigger, Escape und Close, aria-expanded,
// Fokus auf Close-Button beim Öffnen und Rückgabe an den Trigger beim Schließen,
// Aktions-Buttons leiten an Scan/Baseline/Baseline-Entfernen/Settings/Admin-Freigabe weiter.
// Beweist nicht: echtes Browser-Rendering (siehe browser-ddev-smoke).

const element = (id) => ({
    id,
    children: [],
    dataset: {},
    attributes: {},
    hidden: false,
    textContent: '',
    focused: false,
    clicked: 0,
    listeners: {},
    addEventListener(type, callback) { (this.listeners[type] = this.listeners[type] || []).push(callback); },
    setAttribute(name, value) { this.attributes[name] = String(value); },
    getAttribute(name) { return name in this.attributes ? this.attributes[name] : null; },
    focus() { this.focused = true; },
    click() { this.clicked++; (this.listeners.click || []).forEach(cb => cb({ target: this })); },
    closest() { return null; },
});

const ids = [
    'pm-manage-overlay', 'pm-open-manage', 'pm-manage-overlay-close',
    'pm-run-scan', 'pm-tab-snapshots', 'pm-tab-settings',
];
const byId = {};
for (const id of ids) byId[id] = element(id);
byId['pm-manage-overlay'].hidden = true;
byId['pm-open-manage'].setAttribute('aria-expanded', 'false');

const actionScan = element('action-scan');
actionScan.setAttribute('data-manage-action', 'scan');
actionScan.closest = selector => (selector === '[data-manage-action]' ? actionScan : null);
const actionSettings = element('action-settings');
actionSettings.setAttribute('data-manage-action', 'settings');
actionSettings.closest = selector => (selector === '[data-manage-action]' ? actionSettings : null);
const actionBaseline = element('action-baseline');
actionBaseline.setAttribute('data-manage-action', 'baseline');
actionBaseline.closest = selector => (selector === '[data-manage-action]' ? actionBaseline : null);
const actionBaselineClear = element('action-baseline-clear');
actionBaselineClear.setAttribute('data-manage-action', 'baseline-clear');
actionBaselineClear.closest = selector => (selector === '[data-manage-action]' ? actionBaselineClear : null);
const actionBrSetup = element('action-brsetup');
actionBrSetup.setAttribute('data-manage-action', 'br-setup');
actionBrSetup.closest = selector => (selector === '[data-manage-action]' ? actionBrSetup : null);
const actionGrant = element('action-grant');
actionGrant.setAttribute('data-manage-action', 'admin-access');
actionGrant.closest = selector => (selector === '[data-manage-action]' ? actionGrant : null);

const docListeners = {};
const document = {
    readyState: 'complete',
    getElementById: id => byId[id] || null,
    createElement: () => element('anon'),
    querySelectorAll: () => [],
    addEventListener(type, callback) {
        if (type === 'DOMContentLoaded') { callback(); return; }
        (docListeners[type] = docListeners[type] || []).push(callback);
    },
    head: { appendChild() {} },
};
const window = {};
const context = { window, document, console };
vm.createContext(context);
// Absolute Dateipfade als filename, damit die Laufzeit-Coverage (c8) die Ausführung
// dieser Datei zuordnet (Konvention siehe admin-access-smoke.cjs).
const overlayBundleFilename = join(__dirname, '../../js/shared/overlay.js');
const manageOverlayFilename = join(__dirname, '../../js/manage-overlay.js');
vm.runInContext(readFileSync(overlayBundleFilename, 'utf8'), context, { filename: overlayBundleFilename });
vm.runInContext(readFileSync(manageOverlayFilename, 'utf8'), context, { filename: manageOverlayFilename });

// 1: Overlay startet verborgen, Trigger aria-expanded=false
assert.equal(byId['pm-manage-overlay'].hidden, true, 'Overlay startet hidden.');
assert.equal(byId['pm-open-manage'].getAttribute('aria-expanded'), 'false', 'Trigger startet ohne aria-expanded=true.');

// 2: Trigger-Klick öffnet das Overlay, setzt aria-expanded und fokussiert den Close-Button
byId['pm-open-manage'].click();
assert.equal(byId['pm-manage-overlay'].hidden, false, 'Overlay öffnet sich per Trigger.');
assert.equal(byId['pm-open-manage'].getAttribute('aria-expanded'), 'true', 'aria-expanded wird gesetzt.');
assert.equal(byId['pm-manage-overlay-close'].focused, true, 'Fokus liegt nach dem Öffnen auf dem Close-Button.');

// 3: Escape schließt und gibt den Fokus an den Trigger zurück
(docListeners.keydown || []).forEach(cb => cb({ key: 'Escape' }));
assert.equal(byId['pm-manage-overlay'].hidden, true, 'Escape schließt das Overlay.');
assert.equal(byId['pm-open-manage'].getAttribute('aria-expanded'), 'false', 'aria-expanded wird zurückgesetzt.');
assert.equal(byId['pm-open-manage'].focused, true, 'Fokus geht an den Trigger zurück.');

// 4: Close-Button schließt ebenfalls
byId['pm-open-manage'].click();
byId['pm-manage-overlay-close'].click();
assert.equal(byId['pm-manage-overlay'].hidden, true, 'Close-Button schließt das Overlay.');

// 5: Aktions-Buttons leiten weiter (Scan, Baseline, Einstellungen, Admin-Freigabe)
byId['pm-open-manage'].click();
byId['pm-manage-overlay'].listeners.click.forEach(cb => cb({ target: actionScan }));
assert.equal(byId['pm-run-scan'].clicked, 1, 'Scan-Aktion klickt den Scan-Button.');
byId['pm-manage-overlay'].listeners.click.forEach(cb => cb({ target: actionBaseline }));
assert.equal(byId['pm-tab-snapshots'].clicked, 1, 'Baseline-Aktion wechselt in die Snapshots-Ansicht (dort je Snapshot setzbar).');
byId['pm-manage-overlay'].listeners.click.forEach(cb => cb({ target: actionBaselineClear }));
assert.equal(byId['pm-tab-snapshots'].clicked, 2, 'Baseline-Entfernen-Aktion wechselt ebenfalls in die Snapshots-Ansicht (DP-10 Lifecycle).');
byId['pm-manage-overlay'].listeners.click.forEach(cb => cb({ target: actionBrSetup }));
assert.equal(byId['pm-tab-settings'].clicked, 1, 'BR-Gruppen-Aktion aktiviert den Einstellungen-Tab (dort liegt der Erststart).');
assert.equal(byId['pm-manage-overlay'].hidden, true, 'BR-Gruppen-Aktion schließt das Verwaltungs-Overlay.');
byId['pm-open-manage'].click();
byId['pm-manage-overlay'].listeners.click.forEach(cb => cb({ target: actionSettings }));
assert.equal(byId['pm-tab-settings'].clicked, 2, 'Einstellungen-Aktion aktiviert ebenfalls den Settings-Tab.');
assert.equal(byId['pm-manage-overlay'].hidden, true, 'Einstellungen-Aktion schließt das Verwaltungs-Overlay.');
byId['pm-open-manage'].click();
byId['pm-manage-overlay'].listeners.click.forEach(cb => cb({ target: actionGrant }));
assert.equal(byId['pm-manage-overlay'].hidden, true, 'Admin-Freigabe-Aktion schließt das Verwaltungs-Overlay (Admin-Overlay übernimmt).');

console.log('ok - Verwaltungs-Overlay: Fokus, Escape, aria-expanded, Aktions-Weiterleitung');
