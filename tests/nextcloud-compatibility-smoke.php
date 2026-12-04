<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;

return [
    'providerRegistrations' => [
        'flz_data_protection' => [
            OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent::class,
            OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent::class,
            OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent::class,
        ],
    ],
    'uiPath' => '/index.php/apps/flz_permission_matrix/',
    'preGrantUiStatuses' => [200],
    'postGrantUiStatuses' => [200],
    'grantManagerGroups' => ['Datenschutzbeauftragte'],
    'grantService' => TemporaryAdminAccessService::class,
    'permissionProbe' => static function(string $uid): bool {
        $organization = OCP\Server::get(OrganizationSnapshotService::class)->snapshot();
        if (!in_array($organization['status'], ['MISSING', 'INVALID', 'INCOMPATIBLE', 'UNAVAILABLE', 'VALID'], true)) {
            throw new RuntimeException('flz_organization contract did not resolve to a controlled runtime state.');
        }
        if ($organization['status'] !== 'VALID'
            && ($organization['roles'] !== []
                || $organization['areas'] !== []
                || $organization['identity_groups'] !== [])) {
            throw new RuntimeException('A non-valid flz_organization contract exposed semantic mappings.');
        }

        return OCP\Server::get(TemporaryAdminAccessService::class)->hasActiveGrant($uid);
    },
    'apiSmokes' => [
        ['/index.php/apps/flz_permission_matrix/api/state', [200]],
    ],
];
