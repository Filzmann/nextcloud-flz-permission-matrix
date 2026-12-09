<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Adapter\AdapterResult;
use OCA\FlzPermissionMatrix\Adapter\CalendarAdapter;
use OCA\FlzPermissionMatrix\Adapter\CoreAdapter;
use OCA\FlzPermissionMatrix\Adapter\ExternalStorageAdapter;
use OCA\FlzPermissionMatrix\Adapter\FilesAccessControlAdapter;
use OCA\FlzPermissionMatrix\Adapter\FilesAdapter;
use OCA\FlzPermissionMatrix\Adapter\GenericAppAdapter;
use OCA\FlzPermissionMatrix\Adapter\PermissionMatrixAccessAdapter;
use OCA\FlzPermissionMatrix\Adapter\PermissionProviderAdapter;
use OCA\FlzPermissionMatrix\Adapter\SharingAdapter;

/**
 * Zweck: Orchestriert alle Berechtigungsadapter zu einem noch unbewerteten Matrix-Rohbau.
 *
 * Zusammenspiel:
 * - InventoryService liefert Gruppen und Apps, AdapterResult vereinigt die Adapterdaten und
 *   GroupCatalogService ergaenzt die verlustfreie Gruppendarstellung fuer UI und Exporte.
 * - ScannerService fuegt anschliessend Baseline-Bewertung, Summary und Persistenz hinzu.
 */
class MatrixBuilder {
    public function __construct(
        private InventoryService $inventory,
        private GenericAppAdapter $genericApps,
        private CoreAdapter $core,
        private FilesAdapter $files,
        private CalendarAdapter $calendar,
        private SharingAdapter $sharing,
        private FilesAccessControlAdapter $filesAccessControl,
        private ExternalStorageAdapter $externalStorage,
        private PermissionMatrixAccessAdapter $permissionMatrixAccess,
        private PermissionProviderAdapter $permissionProviders,
        private GroupCatalogService $groupCatalog,
        private OrganizationSnapshotService $organization
    ) {
    }

    public function build(): array {
        $result = AdapterResult::empty()
            ->merge($this->genericApps->collect())
            ->merge($this->core->collect())
            ->merge($this->files->collect())
            ->merge($this->calendar->collect())
            ->merge($this->sharing->collect())
            ->merge($this->filesAccessControl->collect())
            ->merge($this->externalStorage->collect())
            ->merge($this->permissionProviders->collect());
        $result = $result->merge($this->permissionMatrixAccess->collect());

        $groups = $this->inventory->groups();
        $organization = $this->organization->snapshot();
        $warnings = $result->warnings();
        if (is_string($organization['warning'] ?? null) && $organization['warning'] !== '') {
            $warnings[] = $organization['warning'];
        }

        return [
            'groups' => $groups,
            'group_catalog' => $this->groupCatalog->catalog($groups, $organization),
            'apps' => $this->inventory->enabledApps(),
            'rows' => $result->rows(),
            'warnings' => array_values(array_unique($warnings)),
            'unsupported_apps' => $result->unsupportedApps(),
            'adapter_status' => $result->adapterStatus(),
            'organization_snapshot' => $organization,
        ];
    }
}
