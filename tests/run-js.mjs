import { spawnSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const checks = [
    ['node', ['--check', 'js/modules/api.js']],
    ['node', ['--check', 'js/modules/render.js']],
    ['node', ['--check', 'js/main.js']],
    ['node', ['--check', 'js/admin.js']],
    ['node', ['--check', 'js/admin-access.js']],
    ['node', ['--check', 'js/manage-overlay.js']],
    ['node', ['tests/js/render-smoke.cjs']],
    ['node', ['tests/js/readonly-cell-popup.cjs']],
    ['node', ['tests/js/approval-switch-smoke.cjs']],
    ['node', ['tests/js/apps-view-smoke.cjs']],
    ['node', ['tests/js/rotated-header-smoke.cjs']],
    ['node', ['tests/js/scroll-snap-smoke.cjs']],
    ['node', ['tests/js/sticky-app-heading-smoke.cjs']],
    ['node', ['tests/js/api-smoke.cjs']],
    ['node', ['tests/js/accessibility-contract.cjs']],
    ['node', ['tests/js/navigation-smoke.cjs']],
    ['node', ['tests/js/admin-access-smoke.cjs']],
    ['node', ['tests/js/admin-demo-smoke.cjs']],
    ['node', ['tests/js/manage-overlay-smoke.cjs']],
    ['node', ['tests/js/shared-bundle-runtime-smoke.cjs']],
];

for (const [command, args] of checks) {
    const display = [command, ...args].join(' ');
    console.log(`> ${display}`);
    const result = spawnSync(command, args, { cwd: root, stdio: 'inherit' });
    if (result.status !== 0) {
        process.exit(result.status || 1);
    }
}

console.log('Filzmann Permission Matrix JavaScript tests passed');
