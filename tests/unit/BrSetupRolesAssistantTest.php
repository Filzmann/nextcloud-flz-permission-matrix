<?php

declare(strict_types=1);

namespace OCP {
    interface IAppConfig {
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array;
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void;
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
    }

    interface IGroup {
        public function getGID(): string;
    }

    interface IGroupManager {
        public function get(string $gid): ?IGroup;
        public function search(string $search, ?int $limit = null, ?int $offset = null): array;
        public function createGroup(string $gid): ?IGroup;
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

    final class RolesAssistantAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string { return (string)($this->values[$key] ?? $default); }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void { $this->values[$key] = $value; }
    }

    final class RolesAssistantGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class RolesAssistantGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids = []) {}
        public array $created = [];
        public function get(string $gid): ?IGroup { return in_array($gid, $this->gids, true) ? new RolesAssistantGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new RolesAssistantGroup($gid), $this->gids));
        }
        public function createGroup(string $gid): ?IGroup {
            if (in_array($gid, $this->gids, true)) {
                return new RolesAssistantGroup($gid);
            }
            $this->gids[] = $gid;
            $this->created[] = $gid;
            return new RolesAssistantGroup($gid);
        }
        public function exists(string $gid): bool { return in_array($gid, $this->gids, true); }
    }

    final class RolesAssistantOrganization extends OrganizationSnapshotService {
        public function __construct(private array $payload) {}
        public function snapshot(): array { return $this->payload; }
    }

    function rolesAssistantService(RolesAssistantGroupManager $groups, RolesAssistantAppConfig $config): BrGroupConfigService {
        $organization = new RolesAssistantOrganization([
            'status' => 'VALID',
            'contract_version' => '1.0',
            'definition_version' => 5,
            'checksum' => 'checksum',
            'roles' => [],
            'areas' => [],
            'identity_groups' => [],
            'warning' => null,
        ]);
        return new BrGroupConfigService(new ConfigService($config), $organization, $groups);
    }

    // Positiv: neue Gruppe wird erst nach explizitem Speichern angelegt (Vorschlag new:<name>)
    $groups = new RolesAssistantGroupManager(['BR-Vorsitz']);
    $config = new RolesAssistantAppConfig();
    $service = rolesAssistantService($groups, $config);
    assertSameValue([], $groups->created, 'Vor dem Speichern wird keine Gruppe automatisch angelegt.');

    $state = $service->save(['member' => 'new:BR-Mitglieder', 'chair' => 'BR-Vorsitz']);
    assertSameValue(['BR-Mitglieder'], $groups->created, 'new:<name> legt die Gruppe beim Speichern explizit an.');
    assertSameValue('BR-Mitglieder', $state['roles']['member']['group_id'], 'Die neu angelegte Gruppe wird der Rolle member zugeordnet.');
    assertSameValue('app-config', $state['roles']['member']['source'], 'Neu angelegte Gruppe ist app-lokal gepinnt.');
    assertSameValue(true, $state['configured'], 'Erststart gilt nach expliziter Anlage als abgeschlossen.');

    // Positiv: frei definierbare fachliche Rolle (z. B. Schichtdisponent) als bestehende Gruppe
    $state = $service->save(['member' => 'BR-Mitglieder', 'roles' => ['disponent' => 'BR-Vorsitz']]);
    assertSameValue('BR-Vorsitz', $state['custom_roles']['disponent']['group_id'] ?? null, 'Fachliche Rolle disponent wird gespeichert.');
    assertSameValue('BR-Mitglieder', $state['roles']['member']['group_id'], 'member bleibt bei Rollen-Update erhalten.');

    // Positiv: fachliche Rolle mit Neuanlage-Vorschlag
    $state = $service->save(['member' => 'BR-Mitglieder', 'roles' => ['pflegefachkraft' => 'new:Pflegefachkraefte']]);
    assertSameValue(['BR-Mitglieder', 'Pflegefachkraefte'], $groups->created, 'Fachliche Rolle kann eine neue Gruppe vorschlagen und anlegen.');
    assertSameValue('Pflegefachkraefte', $state['custom_roles']['pflegefachkraft']['group_id'] ?? null, 'Neue Gruppe der fachlichen Rolle zugeordnet.');

    // Negativ: member bleibt Pflicht
    $threw = false;
    try {
        $service->save(['member' => '', 'roles' => ['disponent' => 'BR-Vorsitz']]);
    } catch (ConfigValidationException $e) {
        $threw = true;
    }
    assertSameValue(true, $threw, 'Ohne Mitgliedergruppe wird der Erststart abgelehnt.');

    // Negativ: ungültiger Gruppenname im Neuanlage-Vorschlag
    $threw = false;
    try {
        $service->save(['member' => "new:bad\x01name"]);
    } catch (ConfigValidationException $e) {
        $threw = true;
    }
    assertSameValue(true, $threw, 'Ungültiger Gruppenname im Vorschlag wird abgelehnt.');
    assertSameValue(['BR-Mitglieder', 'Pflegefachkraefte'], $groups->created, ' abgelehnte Vorschläge legen keine Gruppe an.');

    // Negativ: bestehende Gruppe, die nicht existiert, bleibt unzulässig (ohne new:-Präfix)
    $threw = false;
    try {
        $service->save(['member' => 'Nichtexistente-Gruppe']);
    } catch (ConfigValidationException $e) {
        $threw = true;
    }
    assertSameValue(true, $threw, 'Nicht existierende Gruppe ohne new:-Präfix wird abgelehnt.');
}
