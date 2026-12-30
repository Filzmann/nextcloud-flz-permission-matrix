const assert = require('assert');

global.window = {};
global.document = {
    getElementById() {
        return { innerHTML: '', value: '' };
    }
};

// gleiche Lade-Reihenfolge wie im Template: shared/ui vor modules/render
require('../../js/shared/ui.js');
require('../../js/modules/render.js');

const render = window.PermissionMatrix.render;

// Reiner Geometrie-Helfer: Wie weit muss die App-Überschriftenzeile nach unten
// verschoben werden, damit sie direkt unterhalb des (effektiven) Tabellenkopfs
// klebt — ohne dass sie ihren eigenen App-Bereich verlässt?
assert.strictEqual(typeof render.appHeadingOffset, 'function', 'Helfer appHeadingOffset fehlt');

// Bereich beginnt unterhalb der Klemmkante: noch kein Versatz
assert.strictEqual(render.appHeadingOffset(300, 600, 30, 200), 0, 'Abschnitt noch nicht an der Klemmkante -> kein Versatz');
// Bereich läuft über die Klemmkante hinaus: Versatz bis zur Kante
assert.strictEqual(render.appHeadingOffset(150, 600, 30, 200), 50, 'Versatz = Klemmkante - Abschnittsanfang');
// Klemmkante wird vor dem Abschnittsende erreicht: Versatz bis zur Kante
assert.strictEqual(render.appHeadingOffset(150, 260, 30, 200), 50, 'Kante liegt innerhalb des Abschnitts');
// Abschnitt endet vor der Klemmkante: Überschrift darf nicht über das
// Abschnittsende hinausragen (klemmt am Rest der letzten Berechtigungszeilen)
assert.strictEqual(render.appHeadingOffset(150, 260, 30, 400), 80, 'Klemmung am Abschnittsende: sectionBottom - headingHeight - sectionTop');
// Abschnitt kürzer als die Überschriftenzeile: kein Versatz möglich
assert.strictEqual(render.appHeadingOffset(150, 170, 30, 200), 0, 'Abschnitt kürzer als die Zeile -> kein Versatz');
assert.strictEqual(render.appHeadingOffset(150, 150, 30, 200), 0);
// negative Werte (z. B. Rundung) werden auf 0 geklemmt
assert.strictEqual(render.appHeadingOffset(250, 600, 30, 200), 0);

// bindStickyMatrixHeader klemmt zusätzlich jede App-Überschriftenzeile unterhalb
// des gepinnten Tabellenkopfs und malt einen deckenden Streifen hinter die
// Kopfzeile (sonst sieht man Content durch die transparenten Überstände der
// gedrehten Label hindurchscrollen).
assert.strictEqual(typeof render.bindStickyMatrixHeader, 'function');

function makeClassList() {
    const set = new Set();
    return {
        add(c) { set.add(c); },
        remove(c) { set.delete(c); },
        contains(c) { return set.has(c); }
    };
}

function fakeStickyDom(opts) {
    const headerCell = { style: {}, classList: makeClassList() };
    const thead = {
        offsetHeight: opts.theadHeight,
        querySelectorAll(sel) {
            return sel === 'th' ? [headerCell] : [];
        }
    };
    const headingTh = { style: {}, classList: makeClassList(), offsetHeight: opts.headingHeight };
    const section = {
        querySelector(sel) {
            return sel === 'tr.pm-app-heading th' ? headingTh : null;
        },
        getBoundingClientRect() {
            return { top: opts.sectionTop, bottom: opts.sectionBottom };
        }
    };
    const table = {
        classList: makeClassList(),
        querySelector(sel) { return sel === 'thead' ? thead : null; },
        querySelectorAll(sel) {
            return sel === 'tbody.pm-app-section:not(.pm-app-section-flat)' ? [section] : [];
        }
    };
    const wrapStyle = {
        paddingTop: opts.paddingTop ? `${opts.paddingTop}px` : '',
        setProperty(name, value) { this[name] = value; },
        removeProperty(name) { delete this[name]; }
    };
    const tableWrap = {
        style: wrapStyle,
        scrollWidth: opts.scrollWidth || 1200,
        getBoundingClientRect() {
            return { top: opts.wrapTop, bottom: opts.wrapBottom };
        },
        addEventListener() {},
        removeEventListener() {}
    };
    const appRootStyle = {
        setProperty(name, value) { this[name] = value; },
        removeProperty(name) { delete this[name]; }
    };
    const appRoot = {
        style: appRootStyle,
        getBoundingClientRect() {
            return { top: opts.appTop, bottom: opts.appTop + 800 };
        },
        addEventListener() {},
        removeEventListener() {}
    };
    const root = {
        querySelector(sel) {
            if (sel === '[data-pm-matrix-scroll]') { return tableWrap; }
            if (sel === '#pm-matrix-table') { return table; }
            return null;
        },
        closest(sel) {
            return sel === '#permission-matrix-app' ? appRoot : null;
        }
    };
    return { root, tableWrap, table, headerCell, headingTh, section, appRoot, appRootStyle };
}

// Szenario: Tabelle ist nach oben gescrollt, Header gepinnt (dy > 0), der
// App-Abschnitt liegt mit seinem Anfang oberhalb der Klemmkante -> die
// App-Überschrift wird passend verschoben und der Backdrop-Streifen gesetzt.
{
    const dom = fakeStickyDom({
        appTop: 100, wrapTop: -50, wrapBottom: 2000,
        theadHeight: 22, paddingTop: 180, headingHeight: 34,
        sectionTop: 150, sectionBottom: 900
    });
    const cleanup = render.bindStickyMatrixHeader(dom.root);
    const headerHeight = 22 + 180;
    const desiredTop = 100; // appTop, da wrapTop < appTop
    const dy = desiredTop - (-50);
    assert.strictEqual(dom.headerCell.style.transform, `translateY(${dy}px)`, 'Kopfzelle wird gepinnt');
    assert.strictEqual(dom.tableWrap.style['--pm-header-dy'], `${dy}px`, 'Backdrop-Streifen hängt am selben Versatz');
    assert.strictEqual(dom.tableWrap.style['--pm-header-strip-height'], `${headerHeight}px`, 'Backdrop deckt Kopfzeile inkl. Label-Überstand ab');
    assert.strictEqual(dom.tableWrap.style['--pm-header-strip-width'], '1200px', 'Backdrop deckt die volle Scrollbreite ab');
    const stickTop = desiredTop + headerHeight;
    const expectedHeadingDy = stickTop - 150;
    assert.strictEqual(dom.headingTh.style.transform, `translateY(${expectedHeadingDy}px)`, 'App-Überschrift klemmt direkt unter dem Tabellenkopf');
    assert.strictEqual(dom.headingTh.classList.contains('pm-app-heading-pinned'), true, 'Pinned-Klasse für z-index/Hintergrund gesetzt');
    assert.strictEqual(dom.appRootStyle['--pm-header-height'], `${headerHeight}px`, 'Effektive Kopfhöhe wird als --pm-header-height für das Zeilensnapping (scroll-margin-top) gesetzt');
    cleanup();
    assert.strictEqual(dom.appRootStyle['--pm-header-height'], undefined, 'Cleanup entfernt --pm-header-height wieder');
    assert.strictEqual(dom.headerCell.style.transform, '', 'Cleanup nimmt die Kopfzellen-Verschiebung zurück');
    assert.strictEqual(dom.headingTh.style.transform, '', 'Cleanup nimmt die App-Überschrift-Verschiebung zurück');
    assert.strictEqual(dom.headingTh.classList.contains('pm-app-heading-pinned'), false);
}

// Szenario: App-Abschnitt ist fast durchgescrollt -> Überschrift klemmt am
// Abschnittsende und ragt nicht über die letzte Berechtigungszeile hinaus.
{
    const dom = fakeStickyDom({
        appTop: 100, wrapTop: -50, wrapBottom: 2000,
        theadHeight: 22, paddingTop: 180, headingHeight: 34,
        sectionTop: 700, sectionBottom: 716 // 16px Rest < headingHeight -> maxDy negativ? 716-700-34 = -18 -> 0
    });
    const cleanup = render.bindStickyMatrixHeader(dom.root);
    assert.strictEqual(dom.headingTh.style.transform, '', 'kein Versatz, wenn der Rest des Abschnitts kürzer als die Überschrift ist');
    cleanup();
}

// Szenario: Tabelle noch nicht gepinnt (wrapTop > appTop): App-Überschrift klemmt
// trotzdem unter dem noch in Fluss befindlichen Tabellenkopf.
{
    const dom = fakeStickyDom({
        appTop: 100, wrapTop: 300, wrapBottom: 2000,
        theadHeight: 22, paddingTop: 180, headingHeight: 34,
        sectionTop: 500, sectionBottom: 1200
    });
    const cleanup = render.bindStickyMatrixHeader(dom.root);
    assert.strictEqual(dom.headerCell.style.transform, '', 'Kopfzeile noch nicht gepinnt');
    const stickTop = 300 + 202; // wrapTop + headerHeight
    assert.strictEqual(dom.headingTh.style.transform, `translateY(${stickTop - 500}px)`, 'App-Überschrift klemmt unter dem natürlichen Tabellenkopf');
    assert.strictEqual(dom.tableWrap.style['--pm-header-dy'], undefined, 'kein Backdrop nötig, solange der Kopf in Fluss ist');
    cleanup();
}

console.log('sticky-app-heading-smoke passed');
