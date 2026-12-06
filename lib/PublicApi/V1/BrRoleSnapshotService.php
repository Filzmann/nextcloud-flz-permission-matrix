<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
use OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService;
use Throwable;

/**
 * Öffentliche read-only Projektion der kanonischen BR-Rollenidentitäten
 * (Mitglieder, Vorsitz, Stellvertretung). Vorrang: app-lokale Konfiguration
 * der Berechtigungsmatrix (First-Start), danach die flz_organization-V1-Definition.
 */
final class BrRoleSnapshotService {
    public function __construct(
        private BrGroupConfigService $brGroups,
        private OrganizationSnapshotService $organization,
    ) {
    }

    public function snapshot(): BrRoleSnapshot {
        try {
            $roles = $this->brGroups->roles();
            $member = $roles['member']['group_id'];
            if ($member === null) {
                return new BrRoleSnapshot(false, 1, 0, null, null, null);
            }
            $organization = $this->organization->snapshot();
            $definitionVersion = is_int($organization['definition_version'] ?? null) ? $organization['definition_version'] : 0;

            return new BrRoleSnapshot(
                true,
                max(1, $definitionVersion),
                max(1, $definitionVersion),
                $member,
                $roles['chair']['group_id'],
                $roles['deputy']['group_id'],
            );
        } catch (Throwable) {
            return new BrRoleSnapshot(false, 1, 0, null, null, null);
        }
    }
}
