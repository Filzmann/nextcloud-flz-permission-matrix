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

        return [
            // Wirksam konfiguriert (app-lokal ODER Organisationsvertrag)
            'configured' => $this->setupComplete(),
            // App-lokal gepinnt: erst nach Speichern auf der Erststart-Seite gilt der Erststart als abgeschlossen
            'app_configured' => $this->config->brGroups()['member'] !== '',
            'groups' => $groups,
            'roles' => $roles,
        ];
    }

    /**
     * @param array{member?:string,chair?:string,deputy?:string} $payload
     * @return array{configured:bool, app_configured:bool, groups:array<int,string>, roles:array<string,array{group_id:?string,source:string,candidates:array<int,array{group_id:string,detected_via:string}>}>}
     * @throws ConfigValidationException bei fehlender Mitgliedergruppe, unbekannter Gruppe oder ungültigem Format
     */
    public function save(array $payload): array
    {
        $roles = [];
        foreach (['member', 'chair', 'deputy'] as $role) {
            $roles[$role] = trim((string)($payload[$role] ?? ''));
        }
        if ($roles['member'] === '') {
            throw new ConfigValidationException('Die BR-Mitgliedergruppe ist eine Pflichtangabe für den Erststart.');
        }
        foreach ($roles as $role => $gid) {
            if ($gid === '') {
                continue;
            }
            if (!ConfigService::isValidGroupIdFormat($gid)) {
                throw new ConfigValidationException('BR-Gruppe für Rolle ' . $role . ' ist kein gültiger Gruppenname.');
            }
            if ($this->groups->get($gid) === null) {
                throw new ConfigValidationException('Die Gruppe „' . $gid . '“ existiert nicht.');
            }
        }

        $this->config->saveBrGroups($roles);

        return $this->state();
    }
}
