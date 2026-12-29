<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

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

    /**
     * Kurzformen fachlicher Rollen für die schmalen Matrix-Spaltenköpfe (2026-12-29, Simon),
     * schlüssel rm semantischen Rollenschlüssel aus dem flz_organization-Snapshot.
     * Die Langform bleibt als full_label erhalten.
     */
    private const SHORT_ROLE_LABELS = [
        'bl' => 'BL',
        'deputy_bl' => 'stv. BL',
        'office' => 'BM',
        'care_office' => 'BO',
        'eb' => 'EB',
        'pdl' => 'PDL',
        'deputy_pdl' => 'stv. PDL',
        'pfk' => 'PFK',
        'gf_as' => 'GF-AS',
        'gf_digi' => 'GF-Digi',
        'assistant_gf_digi' => 'GF-Assistenz Digi',
        'staff_hr' => 'Stab-HR',
        'staff_qmb' => 'Stab-QMB',
    ];

    /**
     * Kurzformen für Identitätsgruppen, die nicht als fachliche Rolle im
     * Organisationssnapshot stehen (z. B. Datenschutzbeauftragte = DSB).
     */
    private const SHORT_GROUP_LABELS = [
        'Datenschutzbeauftragte' => 'DSB',
    ];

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
                $label = $semantic['type'] === 'role' && isset(self::SHORT_ROLE_LABELS[$semantic['key']])
                    ? self::SHORT_ROLE_LABELS[$semantic['key']]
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
                $label = self::SHORT_GROUP_LABELS[$group] ?? $group;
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
                ];
            }
        }

        return $semantic;
    }

    private function familyKey(string $group, string $teamPrefix): ?string {
        if ($teamPrefix === '') {
            return null;
        }
        $prefix = preg_quote($teamPrefix, '/');
        foreach (self::FAMILIES as $key => $definition) {
            $suffix = preg_quote((string)$definition['suffix'], '/');
            if (preg_match('/^' . $prefix . '([\p{L}\p{N}]{1,16})' . $suffix . '$/u', $group) === 1) {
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

        if ($teamPrefix !== '' && preg_match('/^' . preg_quote($teamPrefix, '/') . '([\p{L}\p{N}]{1,16})(-Urlaub)?$/u', $group, $matches) === 1) {
            $team = $matches[1];
            $role = ($matches[2] ?? '') === '-Urlaub' ? 'vacation' : 'assistant';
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
