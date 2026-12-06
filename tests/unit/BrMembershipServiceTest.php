<?php

declare(strict_types=1);

namespace OCP {
    interface IAppConfig {
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array;
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool;
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int;
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void;
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void;
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void;
    }
    interface IGroup { public function getGID(): string; }
    interface IGroupManager {
        public function get(string $gid): ?IGroup;
        public function search(string $search, ?int $limit = null, ?int $offset = null): array;
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
    use OCA\FlzPermissionMatrix\Service\BrMembershipService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class BrMembershipAppConfig implements IAppConfig {
        public array $values;
        public function __construct(array $values = []) { $this->values = $values; }
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string { return (string)($this->values[$key] ?? $default); }
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return (bool)($this->values[$key] ?? $default); }
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int { return (int)($this->values[$key] ?? $default); }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void { $this->values[$key] = $value; }
    }

    final class BrMembershipGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class BrMembershipGroupManager implements IGroupManager {
        public function get(string $gid): ?IGroup { return new BrMembershipGroup($gid); }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array { return []; }
    }

    final class BrMembershipOrganizationSnapshot extends OrganizationSnapshotService {
        public function __construct(private array $payload) {}
        public function snapshot(): array { return $this->payload; }
    }

    function brMembershipService(array $orgPayload, array $appValues = []): BrMembershipService {
        $org = new BrMembershipOrganizationSnapshot($orgPayload);
        $brGroups = new BrGroupConfigService(new ConfigService(new BrMembershipAppConfig($appValues)), $org, new BrMembershipGroupManager());
        return new BrMembershipService($brGroups, $org);
    }
}

namespace {

function brOrganizationSnapshot(
    string $status = 'VALID',
    array $identityGroups = ['works_council_member' => ['groupId' => 'BR-Kanonisch', 'label' => 'Betriebsratsmitglieder']],
): array {
    return [
        'status' => $status,
        'contract_version' => $status === 'VALID' ? '1.0' : '',
        'definition_version' => $status === 'VALID' ? 5 : 0,
        'checksum' => $status === 'VALID' ? 'organization-checksum' : '',
        'roles' => [],
        'areas' => [],
        'identity_groups' => $identityGroups,
        'warning' => $status === 'VALID' ? null : 'The organization provider is unavailable.',
    ];
}

$valid = brMembershipService(brOrganizationSnapshot());
assertSameValue('VALID', $valid->snapshot()['status'], 'A valid organization snapshot must provide the canonical works-council membership identity.');
assertSameValue('BR-Kanonisch', $valid->memberGroupId(), 'The canonical BR group must come from flz_organization.');

foreach (['MISSING', 'INCOMPATIBLE', 'INVALID', 'UNAVAILABLE'] as $status) {
    $failed = brMembershipService(brOrganizationSnapshot($status, []));
    assertSameValue($status, $failed->snapshot()['status'], "Organization provider state {$status} must remain fail-closed.");
    assertSameValue(null, $failed->memberGroupId(), "Organization provider state {$status} must not authorize BR access.");
}

$missingIdentity = brMembershipService(brOrganizationSnapshot(identityGroups: []));
assertSameValue('INVALID', $missingIdentity->snapshot()['status'], 'A valid organization snapshot without the canonical BR identity must fail closed.');
assertSameValue(null, $missingIdentity->memberGroupId(), 'A missing identity mapping must not authorize BR access.');

$manipulatedIdentity = brMembershipService(brOrganizationSnapshot(identityGroups: [
    'works_council_member' => ['groupId' => "BR\nInjected", 'label' => 'Betriebsratsmitglieder'],
]));
assertSameValue('INVALID', $manipulatedIdentity->snapshot()['status'], 'A manipulated group identity must fail closed.');
assertSameValue(null, $manipulatedIdentity->memberGroupId(), 'A manipulated identity must not authorize BR access.');

// App-lokale Konfiguration (First-Start) hat Vorrang vor dem Organisationsvertrag ...
$appLocal = brMembershipService(brOrganizationSnapshot(), ['br_group_member' => 'BR-Applokal']);
assertSameValue('VALID', $appLocal->snapshot()['status'], 'An app-local configured BR group must resolve even with a valid organization snapshot.');
assertSameValue('BR-Applokal', $appLocal->memberGroupId(), 'The app-local BR group must take precedence over the organization contract.');

// ... und trägt allein, wenn der Organisationsvertrag fehlt
$appLocalOnly = brMembershipService(brOrganizationSnapshot('MISSING', []), ['br_group_member' => 'BR-Applokal']);
assertSameValue('VALID', $appLocalOnly->snapshot()['status'], 'An app-local configured BR group must resolve even without the organization provider.');
assertSameValue('BR-Applokal', $appLocalOnly->memberGroupId(), 'The app-local BR group must be used without the organization provider.');

echo 'BrMembershipService tests passed' . PHP_EOL;

}
