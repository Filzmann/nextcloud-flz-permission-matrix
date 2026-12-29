<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Organization\V1\TeamGroupCodec;

/**
 * Erzeugt eine historische, verlustfreie Präsentationssicht auf rohe Nextcloud-Gruppen.
 *
 * Semantische Rollen und Bereiche stammen ausschließlich aus dem validierten
 * flz_organization-Snapshot. App-spezifische Filzmann Assistenzplanung-Teamfamilien werden nur dann
 * ergänzt, wenn diese kanonische Organisationsquelle im selben Scan gültig war.
 */
class GroupCatalogService {
    private const FAMILIES = [
        'flzplaner_vacation_visibility' => [
            'label' => 'Filzmann Assistenzplanung · Urlaubssichtbarkeit',
            'full_label' => 'Filzmann Assistenzplanung · Urlaubssichtbarkeit',
            'source_app' => 'flzplaner',
            'suffix' => '-Urlaub',
        ],
        'flzplaner_assistance_teams' => [
            'label' => 'Assistent*innen',
            'full_label' => 'Filzmann Assistenzplanung · Assistenznehmer-Teams',
            'source_app' => 'flzplaner',
            'suffix' => '',
        ],
    ];

    // Kurzformen kommen ausschließlich aus dem flz_organization-Snapshot
    // (shortLabel pro Rolle/Bereich/Identitätsgruppe, 2026-12-29, Simon) —
    // hier wird nichts mehr hartkodiert.

    public function catalog(array $groups, array $organizationSnapshot = []): array {
        $groups = array_values(array_unique(array_map('strval', $groups)));
        $validOrganization = ($organizationSnapshot['status'] ?? '') === 'VALID';
        // Das Team-Gruppenpräfix kommt kanonisch aus dem flz_organization-V1-Vertrag
        // (definition.teamGroupPrefix) und darf nicht hartkodiert geraten werden.
        $teamPrefix = $validOrganization && is_array($organizationSnapshot['definition'] ?? null)
            ? trim((string)($organizationSnapshot['definition']['teamGroupPrefix'] ?? ''))
            : '';
        if (!$validOrganization) {
            $individual = array_map(
                fn(string $group): array => $this->entry(
                    $group,
                    $group,
                    'group',
                    null,
                    null,
                    [$group],
                    'UNKNOWN'
                ),
                $groups
            );
            usort($individual, static fn(array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

            return $individual;
        }

        $semanticGroups = $this->semanticGroups($organizationSnapshot);
        $identityShortLabels = [];
        foreach (is_array($organizationSnapshot['identity_groups'] ?? null) ? $organizationSnapshot['identity_groups'] : [] as $identity) {
            if (is_array($identity) && ($identity['groupId'] ?? '') !== '') {
                $identityShortLabels[(string)$identity['groupId']] = (string)($identity['shortLabel'] ?? $identity['label'] ?? $identity['groupId']);
            }
        }
        $families = [];
        $individual = [];
        foreach ($groups as $group) {
            if (isset($semanticGroups[$group])) {
                $semantic = $semanticGroups[$group];
                // Rollen tragen kein „Rolle · “-Präfix mehr (2026-12-29, Simon);
                // Bereiche behalten „Bereich · “ zur Unterscheidung.
                $fullLabel = $semantic['prefix'] === ''
                    ? $semantic['label']
                    : $semantic['prefix'] . ' · ' . $semantic['label'];
                // Kurzform kommt aus dem flz_organization-Snapshot (shortLabel)
                $label = $semantic['type'] === 'role' && $semantic['short_label'] !== $semantic['label']
                    ? $semantic['short_label']
                    : $fullLabel;
                $individual[] = $this->entry(
                    $group,
                    $label,
                    'group',
                    'flz_organization',
                    null,
                    [$group],
                    'KNOWN',
                    $semantic['type'],
                    $semantic['key'],
                    [[
                        'group' => $group,
                        'label' => $label,
                        'team' => null,
                        'role' => $semantic['type'] === 'role' ? $semantic['key'] : null,
                    ]],
                    $fullLabel
                );
                continue;
            }

            $familyKey = $this->familyKey($group, $teamPrefix);
            if ($familyKey === null) {
                // Identitätsgruppen (z. B. Datenschutzbeauftragte) bekommen ihr
                // Kürzel aus identity_groups des Organisationssnapshots.
                $label = $identityShortLabels[$group] ?? $group;
                $individual[] = $this->entry(
                    $group,
                    $label,
                    'group',
                    null,
                    null,
                    [$group],
                    'UNKNOWN',
                    null,
                    null,
                    null,
                    $group
                );
                continue;
            }

            $families[$familyKey][] = $group;
        }

        $catalog = [];
        foreach (self::FAMILIES as $key => $definition) {
            if (!isset($families[$key])) {
                continue;
            }
            $members = $families[$key];
            sort($members, SORT_NATURAL | SORT_FLAG_CASE);
            $catalog[] = $this->entry(
                'family:' . $key,
                $definition['label'],
                'family',
                $definition['source_app'],
                $key,
                $members,
                'KNOWN',
                'family',
                $key,
                array_map(fn(string $group): array => $this->member($group, $teamPrefix), $members),
                (string)($definition['full_label'] ?? $definition['label'])
            );
        }

        usort($individual, static fn(array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return [...$catalog, ...$individual];
    }

    private function semanticGroups(array $snapshot): array {
        $semantic = [];
        foreach ([
            'roles' => ['type' => 'role', 'prefix' => ''],
            'areas' => ['type' => 'area', 'prefix' => 'Bereich'],
        ] as $collection => $definition) {
            foreach (is_array($snapshot[$collection] ?? null) ? $snapshot[$collection] : [] as $key => $mapping) {
                if (!is_array($mapping)) {
                    continue;
                }
                $groupId = (string)($mapping['groupId'] ?? '');
                if ($groupId === '') {
                    continue;
                }
                $semantic[$groupId] = [
                    'type' => $definition['type'],
                    'prefix' => $definition['prefix'],
                    'key' => (string)$key,
                    'label' => (string)($mapping['label'] ?? $key),
                    'short_label' => (string)($mapping['shortLabel'] ?? $mapping['label'] ?? $key),
                ];
            }
        }

        return $semantic;
    }

    private function familyKey(string $group, string $teamPrefix): ?string {
        foreach (self::FAMILIES as $key => $definition) {
            if (TeamGroupCodec::teamCodeFromGroupId($group, $teamPrefix, 16, (string)$definition['suffix']) !== null) {
                return $key;
            }
        }

        return null;
    }

    private function entry(
        string $key,
        string $label,
        string $type,
        ?string $sourceApp,
        ?string $family,
        array $groups,
        string $meaningStatus,
        ?string $semanticType = null,
        ?string $semanticKey = null,
        ?array $members = null,
        ?string $fullLabel = null
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'full_label' => $fullLabel ?? $label,
            'type' => $type,
            'source_app' => $sourceApp,
            'family' => $family,
            'groups' => array_values($groups),
            'count' => count($groups),
            'meaning_status' => $meaningStatus,
            'semantic_type' => $semanticType,
            'semantic_key' => $semanticKey,
            'members' => $members ?? array_map(fn(string $group): array => $this->member($group), $groups),
        ];
    }

    private function member(string $group, string $teamPrefix = ''): array {
        $team = null;
        $role = null;
        $roleLabel = null;

        $team = TeamGroupCodec::teamCodeFromGroupId($group, $teamPrefix, 16, '-Urlaub');
        if ($team === null) {
            $team = TeamGroupCodec::teamCodeFromGroupId($group, $teamPrefix, 16);
        }
        if ($team !== null) {
            $role = TeamGroupCodec::teamCodeFromGroupId($group, $teamPrefix, 16, '-Urlaub') !== null ? 'vacation' : 'assistant';
            $roleLabel = $role === 'vacation' ? 'Urlaub' : 'Assistenz';
        }

        return [
            'group' => $group,
            'label' => $role === null ? $group : 'Team ' . $team . ' · ' . $roleLabel,
            'team' => $team,
            'role' => $role,
        ];
    }
}
