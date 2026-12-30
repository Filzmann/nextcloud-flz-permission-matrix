<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Service\BrRoleGroupDetector;
use OCP\IGroupManager;

/**
 * Kanonische BR-Gruppen der Berechtigungsmatrix (Mitglieder, Vorsitz, Stellvertretung).
 *
 * Vertrag:
 * - App-lokale Konfiguration (First-Start-Seite, AppConfig br_group_*) hat Vorrang vor dem
 *   flz_organization-Vertrag; ohne beides wird keine Gruppe aufgelöst (fail-closed).
 * - Die automatische Erkennung schlägt vorhandene Gruppen vor: zuerst die Identitätsgruppe des
 *   Organisationsvertrags, dann vorhandende Gruppen per Namensabgleich.
 * - Persistierung läuft ausschließlich über ConfigService; Existenz der Gruppen wird hier gegen
 *   den nativen GroupManager geprüft.
 */
final class BrGroupConfigService
{
    /** @var array<string,string> Rolle -> Identitäts-Schlüssel des flz_organization-Vertrags */
    private const ROLE_IDENTITY_KEYS = [
        'member' => 'works_council_member',
        'chair' => 'works_council_chair',
        'deputy' => 'works_council_deputy',
    ];

    private BrRoleGroupDetector $detector;

    public function __construct(
        private ConfigService $config,
        private OrganizationSnapshotService $organization,
        private IGroupManager $groups,
    ) {
        // Kanonische Namensmuster liegen im Shared-Service (flz_shared).
        $this->detector = new BrRoleGroupDetector($groups);
    }

    /**
     * @return array<string,array{group_id:?string,source:string}>
     */
    public function roles(): array
    {
        $configured = $this->config->brGroups();
        $organization = $this->organization->snapshot();
        $identityGroups = is_array($organization['identity_groups'] ?? null) ? $organization['identity_groups'] : [];

        $roles = [];
        foreach (self::ROLE_IDENTITY_KEYS as $role => $identityKey) {
            if ($configured[$role] !== '') {
                $roles[$role] = ['group_id' => $configured[$role], 'source' => 'app-config'];
                continue;
            }
            $mapping = $identityGroups[$identityKey] ?? null;
            $groupId = is_array($mapping) ? ($mapping['groupId'] ?? null) : null;
            if (is_string($groupId) && ConfigService::isValidGroupIdFormat(trim($groupId))) {
                $roles[$role] = ['group_id' => trim($groupId), 'source' => 'organization'];
                continue;
            }
            $roles[$role] = ['group_id' => null, 'source' => 'none'];
        }

        return $roles;
    }

    public function setupComplete(): bool
    {
        return $this->roles()['member']['group_id'] !== null;
    }

    /**
     * @return array{configured:bool, app_configured:bool, groups:array<int,string>, roles:array<string,array{group_id:?string,source:string,candidates:array<int,array{group_id:string,detected_via:string}>}>}
     */
    public function state(): array
    {
        $roles = $this->roles();
        $groups = $this->detector->existingGroupIds();

        $preferredByRole = [];
        $organization = $this->organization->snapshot();
        $identityGroups = is_array($organization['identity_groups'] ?? null) ? $organization['identity_groups'] : [];
        foreach (self::ROLE_IDENTITY_KEYS as $role => $identityKey) {
            $mapping = $identityGroups[$identityKey] ?? null;
            $identityGroupId = is_array($mapping) ? ($mapping['groupId'] ?? null) : null;
            if (is_string($identityGroupId) && ConfigService::isValidGroupIdFormat(trim($identityGroupId))) {
                $preferredByRole[$role] = trim($identityGroupId);
            }
        }
        $candidatesByRole = $this->detector->candidates($preferredByRole);

        foreach ($roles as $role => $resolved) {
            $candidates = $candidatesByRole[$role] ?? [];
            // Vertragsgruppe wird auch dann als erster Kandidat geführt, wenn sie auf der Instanz noch nicht existiert.
            if (isset($preferredByRole[$role])) {
                $candidates = array_values(array_filter(
                    $candidates,
                    static fn(array $candidate): bool => $candidate['group_id'] !== $preferredByRole[$role],
                ));
                array_unshift($candidates, ['group_id' => $preferredByRole[$role], 'detected_via' => 'organization']);
            }
            $roles[$role]['candidates'] = $candidates;
        }

        $customRoles = [];
        foreach ($this->config->customRoles() as $role => $groupId) {
            $customRoles[$role] = [
                'group_id' => $groupId !== '' ? $groupId : null,
                'source' => $groupId !== '' ? 'app-config' : 'none',
                'candidates' => $candidatesByRole[$role] ?? [],
            ];
        }

        return [
            // Wirksam konfiguriert (app-lokal ODER Organisationsvertrag)
            'configured' => $this->setupComplete(),
            // App-lokal gepinnt: erst nach Speichern auf der Erststart-Seite gilt der Erststart als abgeschlossen
            'app_configured' => $this->config->brGroups()['member'] !== '',
            'groups' => $groups,
            'roles' => $roles,
            'custom_roles' => $customRoles,
        ];
    }

    /**
     * @param array{member?:string,chair?:string,deputy?:string,roles?:array<string,string>} $payload
     *   Pro Rolle entweder bestehende Gruppen-ID oder Neuanlage-Vorschlag "new:<gruppenname>";
     *   "roles" haelt frei definierbare fachliche Rollen (Rolle => Gruppen-ID | new:<name>).
     * @return array{configured:bool, app_configured:bool, groups:array<int,string>, roles:array<string,array{group_id:?string,source:string,candidates:array<int,array{group_id:string,detected_via:string}>}>, custom_roles:array<string,array{group_id:?string,source:string,candidates:array<int,array{group_id:string,detected_via:string}>}>}
     * @throws ConfigValidationException bei fehlender Mitgliedergruppe, unbekannter Gruppe oder ungültigem Format
     */
    public function save(array $payload): array
    {
        $roles = [];
        foreach (['member', 'chair', 'deputy'] as $role) {
            $roles[$role] = $this->resolveGroup($payload[$role] ?? '', $role);
        }
        if ($roles['member'] === '') {
            throw new ConfigValidationException('Die BR-Mitgliedergruppe ist eine Pflichtangabe für den Erststart.');
        }

        $customRoles = [];
        $rawCustom = is_array($payload['roles'] ?? null) ? $payload['roles'] : [];
        foreach ($rawCustom as $role => $value) {
            $roleKey = trim((string)$role);
            if ($roleKey === '' || in_array($roleKey, ['member', 'chair', 'deputy'], true)) {
                throw new ConfigValidationException('Ungültiger Rollen-Schlüssel: ' . $roleKey);
            }
            $customRoles[$roleKey] = $this->resolveGroup($value, $roleKey);
        }

        $this->config->saveBrGroups($roles);
        $this->config->saveCustomRoles($customRoles);

        return $this->state();
    }

    /**
     * Löst eine Rollen-Angabe auf: "new:<name>" legt die Gruppe explizit an (nur beim
     * Speichern, nie automatisch), sonst muss die Gruppe bereits existieren.
     *
     * @throws ConfigValidationException bei ungültigem Format oder fehlender Gruppe
     */
    private function resolveGroup(mixed $value, string $role): string
    {
        $gid = trim((string)$value);
        if ($gid === '') {
            return '';
        }
        if (str_starts_with($gid, 'new:')) {
            $name = trim(substr($gid, 4));
            if ($name === '' || !ConfigService::isValidGroupIdFormat($name)) {
                throw new ConfigValidationException('Neuanlage-Vorschlag für Rolle ' . $role . ' ist kein gültiger Gruppenname.');
            }
            if ($this->groups->get($name) === null) {
                $created = method_exists($this->groups, 'createGroup') ? $this->groups->createGroup($name) : null;
                if ($created === null) {
                    throw new ConfigValidationException('Die Gruppe „' . $name . '“ konnte nicht angelegt werden.');
                }
            }

            return $name;
        }
        if (!ConfigService::isValidGroupIdFormat($gid)) {
            throw new ConfigValidationException('BR-Gruppe für Rolle ' . $role . ' ist kein gültiger Gruppenname.');
        }
        if ($this->groups->get($gid) === null) {
            throw new ConfigValidationException('Die Gruppe „' . $gid . '“ existiert nicht.');
        }

        return $gid;
    }
}
