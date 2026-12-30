<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IAppConfig::class)) {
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
    }

    if (!interface_exists(IGroup::class)) {
        interface IGroup {
            public function getGID(): string;
        }
    }

    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager {
            public function get(string $gid): ?IGroup;
            public function search(string $search, ?int $limit = null, ?int $offset = null): array;
            public function groupExists(string $gid): bool;
            public function createGroup(string $gid): ?IGroup;
        }
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\DpoSetupService;
    use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Service\GroupProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class DpoTestAppConfig implements IAppConfig {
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

    final class DpoTestGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class DpoTestGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function get(string $gid): ?IGroup { return $this->groupExists($gid) ? new DpoTestGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new DpoTestGroup($gid), $this->gids));
        }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
        public function createGroup(string $gid): ?IGroup {
            if ($this->groupExists($gid)) return null;
            $this->gids[] = $gid;
            return new DpoTestGroup($gid);
        }
        /** @return array<string> */
        public function gids(): array { return $this->gids; }
    }

    function dpoService(DpoTestAppConfig $appConfig, DpoTestGroupManager $groups): DpoSetupService {
        return new DpoSetupService(
            new ConfigService($appConfig),
            $groups,
            new GroupProvisioningService($groups),
        );
    }

    function dpoAssertThrows(callable $fn, string $message): void {
        try {
            $fn();
        } catch (ConfigValidationException) {
            return;
        }
        fwrite(STDERR, "FAIL: {$message} — erwartete ConfigValidationException wurde nicht geworfen." . PHP_EOL);
        exit(1);
    }

    // 1) Ausgangszustand: Erststart offen, kanonische Gruppe fehlt, keine Pinne
    $appConfig = new DpoTestAppConfig();
    $groups = new DpoTestGroupManager(['IT', 'Vorstand']);
    $service = dpoService($appConfig, $groups);
    $state = $service->state();
    assertSameValue(false, $state['first_start_done'], 'Ohne gespeicherten Erststart ist first_start_done false.');
    assertSameValue(DpoSetupService::CANONICAL_DPO_GROUP, $state['canonical_group'], 'Kanonische DPO-Gruppe ist Datenschutzbeauftragte.');
    assertSameValue(false, $state['canonical_exists'], 'Kanonische Gruppe existiert anfangs nicht.');
    assertSameValue(null, $state['pinned_group'], 'Anfangs ist keine Gruppe gepinnt.');
    assertSameValue(null, $state['effective_group'], 'Ohne Pinne und ohne kanonische Gruppe ist effective_group null.');
    assertSameValue(['IT', 'Vorstand'], $state['groups'], 'Vorhandene Gruppen werden für die Auswahl gelistet.');

    // 2) Spawn: kanonische Gruppe wird angelegt, gepinnt und Erststart abgeschlossen
    $result = $service->save(['mode' => 'spawn']);
    assertSameValue(true, $groups->groupExists(DpoSetupService::CANONICAL_DPO_GROUP), 'Spawn muss die kanonische Gruppe anlegen.');
    assertSameValue(DpoSetupService::CANONICAL_DPO_GROUP, $result['pinned_group'], 'Nach Spawn ist die kanonische Gruppe gepinnt.');
    assertSameValue(true, $result['first_start_done'], 'Nach Spawn ist der Erststart abgeschlossen.');
    assertSameValue(DpoSetupService::CANONICAL_DPO_GROUP, $service->state()['effective_group'], 'Effective group nach Spawn ist die kanonische Gruppe.');

    // 3) Spawn ist idempotent (Gruppe existiert bereits)
    $result = $service->save(['mode' => 'spawn']);
    assertSameValue(true, $result['first_start_done'], 'Erneuter Spawn bleibt abgeschlossen und fehlerfrei.');

    // 4) Select: vorhandene Gruppe wird gepinnt
    $appConfig = new DpoTestAppConfig();
    $groups = new DpoTestGroupManager(['IT', 'Vorstand']);
    $service = dpoService($appConfig, $groups);
    $result = $service->save(['mode' => 'select', 'group_id' => 'Vorstand']);
    assertSameValue('Vorstand', $result['pinned_group'], 'Select pinnt die gewählte vorhandene Gruppe.');
    assertSameValue(true, $result['first_start_done'], 'Select schließt den Erststart ab.');
    assertSameValue('Vorstand', $service->state()['effective_group'], 'Effective group nach Select ist die gepinnte Gruppe.');
    assertSameValue(false, $groups->groupExists(DpoSetupService::CANONICAL_DPO_GROUP), 'Select darf keine Gruppe spawnen.');

    // 5) Select mit nicht existierender Gruppe wird abgelehnt, ohne State zu ändern
    $appConfig = new DpoTestAppConfig();
    $groups = new DpoTestGroupManager(['IT']);
    $service = dpoService($appConfig, $groups);
    dpoAssertThrows(static fn() => $service->save(['mode' => 'select', 'group_id' => 'Ghost']), 'Select einer fehlenden Gruppe muss abgelehnt werden.');
    assertSameValue('', $appConfig->values['dpo_group'] ?? '', 'Nach abgelehntem Select darf nichts gepinnt sein.');
    assertSameValue(false, $service->state()['first_start_done'], 'Nach abgelehntem Select bleibt der Erststart offen.');

    // 6) Select mit ungültigem Gruppen-ID-Format wird abgelehnt
    dpoAssertThrows(static fn() => $service->save(['mode' => 'select', 'group_id' => '../etc']), 'Select mit ungültigem Format muss abgelehnt werden.');

    // 7) Unbekannter Modus wird abgelehnt
    dpoAssertThrows(static fn() => $service->save(['mode' => 'hack']), 'Unbekannter Modus muss abgelehnt werden.');

    // 8) Defer: Erststart abgeschlossen ohne Pinne und ohne Spawn
    $appConfig = new DpoTestAppConfig();
    $groups = new DpoTestGroupManager(['IT']);
    $service = dpoService($appConfig, $groups);
    $result = $service->save(['mode' => 'defer']);
    assertSameValue(true, $result['first_start_done'], 'Defer schließt den Erststart ab.');
    assertSameValue(null, $result['pinned_group'], 'Defer pinnt keine Gruppe.');
    assertSameValue(false, $groups->groupExists(DpoSetupService::CANONICAL_DPO_GROUP), 'Defer darf nicht spawnen.');

    // 9) Fallback: kanonische Gruppe existiert, keine Pinne -> effective ist kanonisch
    $appConfig = new DpoTestAppConfig();
    $groups = new DpoTestGroupManager(['IT', DpoSetupService::CANONICAL_DPO_GROUP]);
    $service = dpoService($appConfig, $groups);
    assertSameValue(DpoSetupService::CANONICAL_DPO_GROUP, $service->state()['effective_group'], 'Ohne Pinne fällt effective_group auf die vorhandene kanonische Gruppe zurück.');
    assertSameValue(false, $service->state()['first_start_done'], 'Eine vorhandene kanonische Gruppe schließt den Erststart nicht implizit ab.');
}
