const assert = require('assert');
const fs = require('fs');
const path = require('path');

// Scroll-Snap-Vertrag: keine halb angeschnittenen Matrixzeilen beim vertikalen
// Scrollen. Der App-Shell (.flz-app-shell = #permission-matrix-app) ist der
// vertikale Scroll-Container und bekommt proximity-Snap; jede tbody-Zeile ist
// Snap-Ziel mit scroll-margin-top = --pm-header-height (setzt bindStickyMatrixHeader).
const css = fs.readFileSync(path.join(__dirname, '../../css/style.css'), 'utf8');

const rootRule = css.match(/#permission-matrix-app\s*\{[^}]*\}/s);
assert.ok(rootRule, '#permission-matrix-app-Regel fehlt im CSS.');
assert.ok(/scroll-snap-type:\s*y\s+proximity/.test(rootRule[0]), 'App-Shell braucht scroll-snap-type: y proximity (sanftes Snap, freies Scrollen bleibt weich).');

const rowRule = css.match(/#permission-matrix-app\s+\.pm-table\s+tbody\s+tr\s*\{[^}]*\}/s);
assert.ok(rowRule, 'Snap-Regel für Matrix-Zeilen fehlt im CSS.');
assert.ok(/scroll-snap-align:\s*start/.test(rowRule[0]), 'Jede Matrix-Zeile muss scroll-snap-align: start tragen (nie halbe Zeile stehen lassen).');
assert.ok(/scroll-margin-top:\s*var\(--pm-header-height/.test(rowRule[0]), 'scroll-margin-top muss die gepinnte Kopfzeile (--pm-header-height) einräumen.');

console.log('scroll-snap smoke test passed.');
