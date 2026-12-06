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
    use OCA\FlzPermissionMatrix\PublicApi\V1\BrRoleSnapshotService;
    use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class BrRoleAppConfig implements IAppConfig {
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

    final class BrRoleGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class BrRoleGroupManager implements IGroupManager {
        public function get(string $gid): ?IGroup { return new BrRoleGroup($gid); }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array { return []; }
    }

    final class BrRoleOrganizationSnapshotStub extends OrganizationSnapshotService {
        public function __construct(private array $payload) {}
        public function snapshot(): array { return $this->payload; }
    }

    function brRoleOrganizationSnapshot(string $status, array $identityGroups): array {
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

    function brRoleService(array $orgPayload, array $appValues = []): BrRoleSnapshotService {
        $org = new BrRoleOrganizationSnapshotStub($orgPayload);
        $brGroups = new BrGroupConfigService(new ConfigService(new BrRoleAppConfig($appValues)), $org, new BrRoleGroupManager());
        return new BrRoleSnapshotService($brGroups, $org);
    }

    $orgIdentities = [
        'works_council_member' => ['groupId' => 'BR-Kanonisch', 'label' => 'Betriebsratsmitglieder'],
        'works_council_chair' => ['groupId' => 'BR-Vorsitz', 'label' => 'Betriebsratsvorsitzende'],
        'works_council_deputy' => ['groupId' => 'BR-Stellvertretung', 'label' => 'Stellvertretende Betriebsratsvorsitzende'],
    ];

    $service = brRoleService(brRoleOrganizationSnapshot('VALID', $orgIdentities));
    $snapshot = $service->snapshot();
    assertSameValue('1.0', $snapshot->contractVersion(), 'BR role contract version must be 1.0.');
    assertSameValue(true, $snapshot->isValid(), 'A valid organization snapshot must produce a valid BR role snapshot.');
    assertSameValue('BR-Kanonisch', $snapshot->memberGroupId(), 'Member group must come from the canonical identity.');
    assertSameValue('BR-Vorsitz', $snapshot->chairGroupId(), 'Chair group must come from the canonical identity.');
    assertSameValue('BR-Stellvertretung', $snapshot->deputyGroupId(), 'Deputy group must come from the canonical identity.');
    assertSameValue(64, strlen($snapshot->checksum()), 'The BR role checksum must be a sha256 hex digest.');

    $broken = brRoleService(brRoleOrganizationSnapshot('MISSING', []));
    $invalid = $broken->snapshot();
    assertSameValue(false, $invalid->isValid(), 'A missing organization provider must produce an invalid BR role snapshot.');
    assertSameValue(null, $invalid->memberGroupId(), 'An invalid BR role snapshot must not expose group identities.');
    assertSameValue(null, $invalid->chairGroupId(), 'An invalid BR role snapshot must not expose group identities.');
    assertSameValue(null, $invalid->deputyGroupId(), 'An invalid BR role snapshot must not expose group identities.');

    // App-lokale Konfiguration (First-Start) hat Vorrang vor dem Organisationsvertrag
    $appLocal = brRoleService(
        brRoleOrganizationSnapshot('VALID', $orgIdentities),
        ['br_group_member' => 'BR-Applokal', 'br_group_chair' => 'BR-Vorsitz-Applokal'],
    );
    $appLocalSnapshot = $appLocal->snapshot();
    assertSameValue(true, $appLocalSnapshot->isValid(), 'App-local configured BR groups must produce a valid snapshot.');
    assertSameValue('BR-Applokal', $appLocalSnapshot->memberGroupId(), 'App-local member group must take precedence.');
    assertSameValue('BR-Vorsitz-Applokal', $appLocalSnapshot->chairGroupId(), 'App-local chair group must take precedence.');
    assertSameValue('BR-Stellvertretung', $appLocalSnapshot->deputyGroupId(), 'Deputy group must still fall back to the organization contract.');

    // Ohne beides: fail-closed
    $empty = brRoleService(brRoleOrganizationSnapshot('MISSING', []));
    assertSameValue(false, $empty->snapshot()->isValid(), 'Without app-local config and organization provider the snapshot must be invalid.');

    echo 'BrRoleSnapshotService tests passed' . PHP_EOL;
}
