<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Service\GroupProvisioningService;
use OCP\IGroupManager;

/**
 * DPO-Erststart der Berechtigungsmatrix (BPM-DPO-FIRSTSTART).
 *
 * Vertrag:
 * - Kanonische DPO-Gruppe ist `Datenschutzbeauftragte` (Konvention aus
 *   flz_organization/flz_data_protection). App-lokale Pinne (AppConfig
 *   `dpo_group`) hat Vorrang; ohne Pinne gilt die kanonische Gruppe, sofern
 *   sie existiert (fail-closed: sonst keine effektive DPO-Gruppe).
 * - Der Erststart-Dialog bietet: vorhandene Gruppe wählen (select), kanonische
 *   Gruppe neu spawnen (spawn, idempotent via flz_shared GroupProvisioningService)
 *   oder „Später einrichten" (defer). Jeder Abschluss setzt `first_start_done`.
 * - Gruppen bleiben native Nextcloud-Gruppen; gespawnt wird ausschließlich
 *   die kanonische Gruppe, nie eine frei benannte.
 */
final class DpoSetupService
{
    public const CANONICAL_DPO_GROUP = 'Datenschutzbeauftragte';

    public function __construct(
        private ConfigService $config,
        private IGroupManager $groups,
        private GroupProvisioningService $provisioning,
    ) {
    }

    public function firstStartDone(): bool
    {
        return $this->config->firstStartDone();
    }

    /**
     * @return array{first_start_done:bool, canonical_group:string, canonical_exists:bool,
     *   pinned_group:?string, effective_group:?string, groups:array<int,string>}
     */
    public function state(): array
    {
        $pinned = $this->config->dpoGroup();
        $canonicalExists = $this->groups->groupExists(self::CANONICAL_DPO_GROUP);

        return [
            'first_start_done' => $this->firstStartDone(),
            'canonical_group' => self::CANONICAL_DPO_GROUP,
            'canonical_exists' => $canonicalExists,
            'pinned_group' => $pinned !== '' ? $pinned : null,
            'effective_group' => $this->effectiveGroup(),
            'groups' => $this->existingGroupIds(),
        ];
    }

    public function effectiveGroup(): ?string
    {
        $pinned = $this->config->dpoGroup();
        if ($pinned !== '') {
            return $pinned;
        }
        return $this->groups->groupExists(self::CANONICAL_DPO_GROUP) ? self::CANONICAL_DPO_GROUP : null;
    }

    /**
     * @param array{mode?:string, group_id?:string} $payload
     * @return array{first_start_done:bool, canonical_group:string, canonical_exists:bool,
     *   pinned_group:?string, effective_group:?string, groups:array<int,string>, spawned:bool}
     * @throws ConfigValidationException bei unbekanntem Modus, fehlender/ungültiger Gruppe
     */
    public function save(array $payload): array
    {
        $mode = $payload['mode'] ?? '';
        $spawned = false;

        switch ($mode) {
            case 'spawn':
                $created = $this->provisioning->ensureGroups([self::CANONICAL_DPO_GROUP]);
                $spawned = in_array(self::CANONICAL_DPO_GROUP, $created, true);
                $this->config->setDpoGroup(self::CANONICAL_DPO_GROUP);
                break;
            case 'select':
                $groupId = trim((string)($payload['group_id'] ?? ''));
                if ($groupId === '' || !ConfigService::isValidGroupIdFormat($groupId)) {
                    throw new ConfigValidationException('Die gewählte DPO-Gruppe ist kein gültiger Gruppenname.');
                }
                if ($this->groups->get($groupId) === null) {
                    throw new ConfigValidationException('Die gewählte DPO-Gruppe existiert nicht.');
                }
                $this->config->setDpoGroup($groupId);
                break;
            case 'defer':
                break;
            default:
                throw new ConfigValidationException('Unbekannter Erststart-Modus für die DPO-Rolle.');
        }

        $this->config->markFirstStartDone();

        return $this->state() + ['spawned' => $spawned];
    }

    /** @return array<int,string> */
    private function existingGroupIds(): array
    {
        $ids = [];
        foreach ($this->groups->search('') as $group) {
            $ids[] = $group->getGID();
        }
        sort($ids);

        return $ids;
    }
}
