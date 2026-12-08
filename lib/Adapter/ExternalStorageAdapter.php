<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Adapter;

use OCA\FlzPermissionMatrix\Model\MatrixRow;
use OCA\FlzPermissionMatrix\Service\InventoryService;

/**
 * Read-only Adapter für externe Speicher (files_external).
 *
 * Evaluiert 2026-12-08 (BPM-FOLDER-RIGHTS, NC 33–35): Es existiert kein
 * öffentlicher OCP-Vertrag für externe Speicher (lib/public enthält kein
 * OCP\Files\External), und private Backends, fremde Tabellen oder Reflection
 * bleiben ausgeschlossen. Daher werden keine Rechte behauptet: UNKNOWN mit
 * sichtbarem Warning (fail-closed). Dateiinhalte und Mount-Konfigurationen
 * bleiben ausgeschlossen.
 */
class ExternalStorageAdapter implements PermissionAdapterInterface {
    public function __construct(
        private InventoryService $inventory
    ) {
    }

    public function supports(string $appId): bool {
        return $appId === 'files_external';
    }

    public function collect(): AdapterResult {
        if (!$this->inventory->isAppEnabled('files_external')) {
            return AdapterResult::empty();
        }

        $warning = 'Externe Speicher: kein öffentlicher OCP-Vertrag in NC 33–35 (kein OCP\\Files\\External) — Mounts und deren Rechte bleiben UNKNOWN, bis ein öffentlicher read-only Vertrag nachweisbar ausreicht.';

        return new AdapterResult([
            new MatrixRow(
                'ExternalStorage',
                'files_external',
                'Externe Speicher',
                'Mounts',
                'unbekannt',
                'UNKNOWN',
                'adapter',
                'low',
                array_fill_keys($this->inventory->groups(), '?'),
                [$warning]
            ),
        ], [$warning], [], [[
            'app_id' => 'files_external',
            'adapter' => self::class,
            'status' => 'PARTIAL',
            'confidence' => 'low',
            'warnings' => [$warning],
        ]]);
    }

    public function getConfidence(): string {
        return 'low';
    }

    public function getWarnings(): array {
        return [];
    }
}
