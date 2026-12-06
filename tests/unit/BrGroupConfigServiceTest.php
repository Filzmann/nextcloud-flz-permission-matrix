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

    interface IGroup {
        public function getGID(): string;
    }

    interface IGroupManager {
        public function get(string $gid): ?IGroup;
        public function search(string $search, ?int $limit = null, ?int $offset = null): array;
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class BrGroupTestAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string { return (string)($this->values[$key] ?? $default); }
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return (bool)($this->values[$key] ?? $default); }
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int { return (int)($this->values[$key] ?? $default); }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void { $this->values[$key] = $value; }
    }

    final class BrGroupTestGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class BrGroupTestGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function get(string $gid): ?IGroup { return in_array($gid, $this->gids, true) ? new BrGroupTestGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new BrGroupTestGroup($gid), $this->gids));
        }
    }

    final class BrGroupTestOrganization extends OrganizationSnapshotService {
        public function __construct(private array $payload) {}
        public function snapshot(): array { return $this->payload; }
    }

    function brOrgPayload(array $identityGroups = ['works_council_member' => ['groupId' => 'BR-Org', 'label' => 'Betriebsratsmitglieder']]): array {
        return [
            'status' => 'VALID',
            'contract_version' => '1.0',
            'definition_version' => 5,
            'checksum' => 'checksum',
            'roles' => [],
            'areas' => [],
            'identity_groups' => $identityGroups,
            'warning' => null,
        ];
    }

    function brService(BrGroupTestAppConfig $appConfig, array $orgIdentity, array $gids): BrGroupConfigService {
        return new BrGroupConfigService(
            new ConfigService($appConfig),
            new BrGroupTestOrganization(brOrgPayload($orgIdentity)),
            new BrGroupTestGroupManager($gids),
        );
    }

    function assertThrows(callable $fn, string $message): void {
        try {
            $fn();
        } catch (ConfigValidationException) {
            return;
        }
        fwrite(STDERR, "FAIL: {$message} — erwartete ConfigValidationException wurde nicht geworfen." . PHP_EOL);
        exit(1);
    }

    $gids = ['BR-Mitglieder', 'Betriebsrat', 'BR-Vorsitzende', 'BR-Stellvertreter', 'IT'];

    // 1) Fallback auf Organisationsvertrag, wenn app-lokal nichts konfiguriert ist
    $appConfig = new BrGroupTestAppConfig();
    $service = brService($appConfig, ['works_council_member' => ['groupId' => 'BR-Org', 'label' => 'Betriebsratsmitglieder']], $gids);
    $roles = $service->roles();
    assertSameValue('BR-Org', $roles['member']['group_id'], 'Ohne app-lokale Konfiguration muss die BR-Mitgliedergruppe aus dem Organisationsvertrag kommen.');
    assertSameValue('organization', $roles['member']['source'], 'Quelle ohne app-lokale Konfiguration ist der Organisationsvertrag.');
    assertSameValue(true, $service->setupComplete(), 'Mit Organisationsvertrag-Identität ist das Setup abgeschlossen.');

    // 2) App-lokale Konfiguration schlägt Organisationsvertrag
    $appConfig = new BrGroupTestAppConfig();
    $appConfig->values['br_group_member'] = 'BR-Mitglieder';
    $service = brService($appConfig, ['works_council_member' => ['groupId' => 'BR-Org', 'label' => 'x']], $gids);
    $roles = $service->roles();
    assertSameValue('BR-Mitglieder', $roles['member']['group_id'], 'App-lokale BR-Gruppe muss Vorrang vor dem Organisationsvertrag haben.');
    assertSameValue('app-config', $roles['member']['source'], 'Quelle bei app-lokaler Konfiguration ist app-config.');

    // 3) Weder app-lokal noch Organisation: keine Gruppe, Setup offen
    $service = brService(new BrGroupTestAppConfig(), [], $gids);
    $roles = $service->roles();
    assertSameValue(null, $roles['member']['group_id'], 'Ohne jede Quelle darf keine BR-Gruppe aufgelöst werden.');
    assertSameValue('none', $roles['member']['source'], 'Quelle ohne Belegung ist none.');
    assertSameValue(false, $service->setupComplete(), 'Ohne BR-Mitgliedergruppe ist das Setup nicht abgeschlossen.');

    // 4) Automatische Erkennung: Org-Identität zuerst, dann Namensabgleich vorhandener Gruppen
    $appConfig = new BrGroupTestAppConfig();
    $service = brService($appConfig, ['works_council_member' => ['groupId' => 'BR-Org', 'label' => 'x']], $gids);
    $state = $service->state();
    assertSameValue(true, $state['configured'], 'Mit Org-Identität ist das Setup wirksam konfiguriert.');
    assertSameValue(false, $state['app_configured'], 'Ohne app-lokale Festlegung ist der Erststart noch offen (app_configured=false).');
    $memberCandidates = array_map(static fn(array $c): string => $c['group_id'] . ':' . $c['detected_via'], $state['roles']['member']['candidates']);
    assertSameValue('BR-Org:organization', $memberCandidates[0] ?? null, 'Erster Kandidat der Mitglieder-Erkennung ist die Org-Identität.');
    assertSameValue(true, in_array('BR-Mitglieder:name-match', $memberCandidates, true), 'BR-Mitglieder muss per Namensabgleich erkannt werden.');
    assertSameValue(true, in_array('Betriebsrat:name-match', $memberCandidates, true), 'Betriebsrat muss per Namensabgleich erkannt werden.');
    assertSameValue(false, in_array('IT:name-match', $memberCandidates, true), 'IT darf nicht als BR-Mitglieder-Kandidat erkannt werden.');
    assertSameValue(true, in_array('BR-Vorsitzende:name-match', array_map(static fn(array $c): string => $c['group_id'] . ':' . $c['detected_via'], $state['roles']['chair']['candidates']), true), 'Vorsitz-Kandidat per Namensabgleich.');
    $expectedGroups = $gids;
    sort($expectedGroups, SORT_NATURAL | SORT_FLAG_CASE);
    assertSameValue($expectedGroups, $state['groups'], 'Alle vorhandenen Gruppen stehen als Optionen bereit.');

    // 5) save(): Validierung und Persistenz
    $appConfig = new BrGroupTestAppConfig();
    $service = brService($appConfig, [], $gids);
    assertThrows(fn() => $service->save(['member' => '', 'chair' => '', 'deputy' => '']), 'Leere Mitgliedergruppe darf nicht gespeichert werden (Setup unvollständig).');
    assertThrows(fn() => $service->save(['member' => 'GibtsNicht', 'chair' => '', 'deputy' => '']), 'Nicht existierende Gruppe darf nicht gespeichert werden.');
    assertThrows(fn() => $service->save(['member' => "BR\nInjected", 'chair' => '', 'deputy' => '']), 'Ungültiges Gruppenformat darf nicht gespeichert werden.');
    $state = $service->save(['member' => 'BR-Mitglieder', 'chair' => 'BR-Vorsitzende', 'deputy' => '']);
    assertSameValue(true, $state['configured'], 'Nach dem Speichern ist das Setup abgeschlossen.');
    assertSameValue(true, $state['app_configured'], 'Nach dem Speichern ist der Erststart app-lokal abgeschlossen.');
    assertSameValue('BR-Mitglieder', $state['roles']['member']['group_id'], 'Gespeicherte Mitgliedergruppe muss aufgelöst werden.');
    assertSameValue('app-config', $state['roles']['member']['source'], 'Nach dem Speichern ist die Quelle app-config.');
    assertSameValue('BR-Mitglieder', $appConfig->values['br_group_member'] ?? null, 'Mitgliedergruppe muss in der AppConfig persistiert sein.');
    assertSameValue('BR-Vorsitzende', $appConfig->values['br_group_chair'] ?? null, 'Vorsitz-Gruppe muss persistiert sein.');
    assertSameValue('', $appConfig->values['br_group_deputy'] ?? null, 'Leere Stellvertretung wird als leer persistiert.');
    assertSameValue(null, $state['roles']['deputy']['group_id'], 'Leere Stellvertretung bleibt unaufgelöst.');

    echo 'BrGroupConfigService tests passed' . PHP_EOL;
}
