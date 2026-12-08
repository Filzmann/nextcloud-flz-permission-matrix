<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Adapter;

use OCA\FlzPermissionMatrix\Model\MatrixRow;
use OCA\FlzPermissionMatrix\Service\InventoryService;

class FilesAccessControlAdapter implements PermissionAdapterInterface {
    public function __construct(
        private InventoryService $inventory
    ) {
    }

    public function supports(string $appId): bool {
        return $appId === 'files_accesscontrol';
    }

    public function collect(): AdapterResult {
        if (!$this->inventory->isAppEnabled('files_accesscontrol')) {
            return AdapterResult::empty();
        }

        $warning = 'Files Access Control ist negativlogisch; NC 33–35 bietet keinen öffentlichen OCP-Vertrag für ACL-Regeln — Regelgruppen bleiben UNKNOWN und werden nicht als erlaubt dargestellt (evaluiert 2026-12-08, BPM-FOLDER-RIGHTS).';

        return new AdapterResult([
            new MatrixRow(
                'FilesAccessControl',
                'files_accesscontrol',
                'Files Access Control',
                'Regelgruppen',
                'deny / Upload-Block',
                'UNKNOWN',
                'adapter',
                'low',
                array_fill_keys($this->inventory->groups(), '?'),
                [$warning]
            ),
        ], [$warning], [], [[
            'app_id' => 'files_accesscontrol',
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
