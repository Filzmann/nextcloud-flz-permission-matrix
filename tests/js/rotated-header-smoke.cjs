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

const render = window.PermissionMatrix.render;

// Reiner Geometrie-Helfer: Ein 45° gedrehtes Label-Box (Breite w, Höhe h) ragt
// um (w + h) * sin(45°) über den Zellboden hinaus. Die quadratische Header-Zelle
// ist cellHeight hoch — was darüber hinausragt, braucht Platz über der Kopfzeile,
// damit der Text in voller Länge sichtbar bleibt.
assert.strictEqual(typeof render.rotatedGroupHeaderPadding, 'function', 'Helfer fuer die Höhe der gedrehten Spaltenüberschriften fehlt');
assert.strictEqual(render.rotatedGroupHeaderPadding([], 48), 0);
assert.strictEqual(render.rotatedGroupHeaderPadding([{ width: 0, height: 0 }], 48), 0);
assert.strictEqual(render.rotatedGroupHeaderPadding([{ width: 50, height: 10 }], 48), 0, 'Label kürzer als die Zelldiagonale braucht keinen Extrabplatz');
assert.strictEqual(render.rotatedGroupHeaderPadding([{ width: 200, height: 20 }], 48), Math.ceil(220 * Math.SQRT1_2 - 48), 'volle Label-Länge UND Label-Höhe zählen (zweizeilig), nicht die Zellbreite');
assert.strictEqual(render.rotatedGroupHeaderPadding([{ width: 100, height: 10 }, { width: 300, height: 30 }, { width: 50, height: 5 }], 48), Math.ceil(330 * Math.SQRT1_2 - 48), 'nur das längste Label zählt');

// Effektive Header-Höhe für die Klemmung beim vertikalen Scrollen: Die gepinnte
// Kopfzeile muss die gesamte gedrehte Überschrift aufnehmen, sonst läuft der
// Content sichtbar unter den Überschriften durch.
assert.strictEqual(typeof render.groupHeaderExtent, 'function', 'Helfer für die effektive Header-Höhe fehlt');
assert.strictEqual(render.groupHeaderExtent([], 48), 48, 'ohne Überstand bleibt die Zellhöhe');
assert.strictEqual(render.groupHeaderExtent([{ width: 200, height: 20 }], 48), 48 + Math.ceil(220 * Math.SQRT1_2 - 48), 'Zellhöhe + Überstand des längsten Labels');

// fitRotatedGroupHeaders misst die gerenderten Header und setzt das nötige
// padding-top am Scroll-Wrapper, damit die gedrehten Überschriften oben nicht
// abgeschnitten werden. Die Cleanup-Funktion stellt den alten Wert wieder her.
assert.strictEqual(typeof render.fitRotatedGroupHeaders, 'function', 'DOM-Anpassung der gedrehten Header fehlt');

function fakeRoot(boxes, cellHeight) {
    const heads = boxes.map((b) => ({ offsetWidth: b.width, offsetHeight: b.height }));
    const groupCol = { offsetHeight: cellHeight };
    const thead = {
        querySelectorAll(sel) {
            if (sel === 'th.pm-group-col') {
                return [groupCol];
            }
            if (sel === 'th.pm-group-col .pm-group-head') {
                return heads;
            }
            return [];
        }
    };
    const wrap = { style: { paddingTop: '', paddingRight: '' } };
    return {
        wrap,
        heads,
        groupCol,
        querySelector(sel) {
            if (sel === '[data-pm-matrix-scroll]') {
                return wrap;
            }
            if (sel === '#pm-matrix-table thead') {
                return thead;
            }
            return null;
        }
    };
}

const root = fakeRoot([{ width: 120, height: 18 }, { width: 260, height: 36 }, { width: 80, height: 18 }], 48);
const cleanup = render.fitRotatedGroupHeaders(root);
assert.strictEqual(root.wrap.style.paddingTop, `${Math.ceil((260 + 36) * Math.SQRT1_2 - 48)}px`, 'padding-top deckt das längste gedrehte Label inkl. zweiter Zeile ab');
assert.strictEqual(root.wrap.style.paddingRight, `${Math.ceil((260 + 36) * Math.SQRT1_2 - 48)}px`, 'padding-right deckt den rechten Überstand des letzten Labels ab, damit der Wrap (overflow-x) nichts abschneidet');
cleanup();
assert.strictEqual(root.wrap.style.paddingTop, '', 'Cleanup stellt padding-top wieder her');
assert.strictEqual(root.wrap.style.paddingRight, '', 'Cleanup stellt padding-right wieder her');

// kurze Labels (kürzer als die Zelldiagonale) brauchen keinen Extrabplatz
const shortRoot = fakeRoot([{ width: 40, height: 18 }, { width: 50, height: 10 }], 48);
render.fitRotatedGroupHeaders(shortRoot);
assert.strictEqual(shortRoot.wrap.style.paddingTop, '', 'kein padding-top nötig, wenn alle Label in die quadratische Zelle passen');

// ohne Tabelle/Wrap bleibt die Funktion safely no-op
const emptyCleanup = render.fitRotatedGroupHeaders({ querySelector: () => null });
assert.strictEqual(typeof emptyCleanup, 'function');
emptyCleanup();

// Nachgelagerte Schriften (erstes Öffnen nach Reload sonst zu flach):
// fitRotatedGroupHeaders misst erneut, sobald document.fonts.ready feuert.
{
    const prevFonts = global.document.fonts;
    let fontApplied = 0;
    global.document.fonts = {
        ready: { then(cb) { fontApplied++; cb(); } },
        addEventListener() {},
        removeEventListener() {}
    };
    const fontRoot = fakeRoot([{ width: 260, height: 36 }], 48);
    render.fitRotatedGroupHeaders(fontRoot);
    assert.strictEqual(fontApplied, 1, 'fonts.ready stößt ein erneutes Messen an');
    assert.strictEqual(fontRoot.wrap.style.paddingTop, `${Math.ceil(296 * Math.SQRT1_2 - 48)}px`);
    global.document.fonts = prevFonts;
}

// Panel erst versteckt (Matrix-Tab nicht aktiv): Messungen sind 0 — sobald der
// Wrap sichtbar wird (ResizeObserver feuert), wird erneut gemessen.
{
    const observers = [];
    const prevRO = global.window.ResizeObserver;
    global.window.ResizeObserver = class {
        constructor(cb) { this.cb = cb; observers.push(this); }
        observe() {}
        disconnect() { this.disconnected = true; }
    };
    const hiddenRoot = fakeRoot([{ width: 0, height: 0 }], 0);
    const cleanup = render.fitRotatedGroupHeaders(hiddenRoot);
    assert.strictEqual(hiddenRoot.wrap.style.paddingTop, '', 'verstecktes Panel: noch kein padding-top');
    assert.strictEqual(observers.length >= 1, true, 'ResizeObserver hängt am Wrap, damit Sichtbarwerden nachgemessen wird');
    hiddenRoot.groupCol.offsetHeight = 48;
    hiddenRoot.heads[0].offsetWidth = 260;
    hiddenRoot.heads[0].offsetHeight = 36;
    observers[observers.length - 1].cb();
    assert.strictEqual(hiddenRoot.wrap.style.paddingTop, `${Math.ceil(296 * Math.SQRT1_2 - 48)}px`, 'nach Sichtbarwerden wird das padding-top korrekt gesetzt');
    cleanup();
    assert.strictEqual(observers[observers.length - 1].disconnected, true, 'Cleanup trennt den ResizeObserver');
    global.window.ResizeObserver = prevRO;
}

console.log('rotated-header-smoke passed');
