<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Writer für App-Gruppenrechte (App-Nutzung, object_type 'App').
 *
 * Nutzt ausschließlich die native Ablage, die auch der Nextcloud-Core liest:
 * AppConfig-Schlüssel `enabled` der jeweiligen App — 'yes' bedeutet „für alle
 * Gruppen freigegeben“, sonst eine JSON-Liste der Gruppen-IDs. Es wird keine
 * parallele Rechtequelle aufgebaut.
 */
final class AppGroupWriter implements RightWriterInterface {
    public function __construct(
        private IAppConfig $appConfig,
        private IGroupManager $groupManager,
    ) {
    }

    public function supports(string $objectType, string $object, string $appId): bool {
        return $objectType === 'App' && $appId !== '';
    }

    public function grant(string $object, string $appId, string $group, string $objectType = '', string $permissionType = ''): array {
        $this->assertGroup($group);
        $before = $this->read($appId);
        $beforeLabel = $before === 'yes' ? 'yes' : (string)json_encode($before, JSON_UNESCAPED_UNICODE);
        if ($before === 'yes') {
            return ['before' => 'yes', 'after' => 'yes'];
        }
        if (in_array($group, $before, true)) {
            return ['before' => $beforeLabel, 'after' => $beforeLabel];
        }
        $groups = $before;
        $groups[] = $group;
        sort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $after = json_encode(array_values(array_unique($groups)), JSON_UNESCAPED_UNICODE);
        $this->appConfig->setValueString($appId, 'enabled', (string)$after);

        return ['before' => $beforeLabel, 'after' => (string)$after];
    }

    public function revoke(string $object, string $appId, string $group, string $objectType = '', string $permissionType = ''): array {
        $this->assertGroup($group);
        $before = $this->read($appId);
        if ($before !== 'yes' && !in_array($group, $before, true)) {
            return ['before' => (string)json_encode($before, JSON_UNESCAPED_UNICODE), 'after' => (string)json_encode($before)];
        }
        if ($before === 'yes') {
            // „Für alle“ auflösen: alle bekannten Gruppen außer der entfernten.
            $all = [];
            foreach ($this->groupManager->search('', 10000, 0) as $knownGroup) {
                $all[] = $knownGroup->getGID();
            }
            $groups = array_values(array_diff($all, [$group]));
        } else {
            $groups = array_values(array_diff($before, [$group]));
        }
        sort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $after = (string)json_encode($groups, JSON_UNESCAPED_UNICODE);
        $this->appConfig->setValueString($appId, 'enabled', $after);

        return ['before' => $before === 'yes' ? 'yes' : (string)json_encode($before, JSON_UNESCAPED_UNICODE), 'after' => $after];
    }

    /** @return list<string>|'yes' */
    private function read(string $appId): array|string {
        $raw = $this->appConfig->getValueString($appId, 'enabled', 'yes');
        if ($raw === 'yes' || $raw === '') {
            return 'yes';
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new ConfigValidationException('Die App-Gruppenbeschränkung von ' . $appId . ' ist nicht lesbar.');
        }

        return array_values(array_map('strval', $decoded));
    }

    private function assertGroup(string $group): void {
        if ($group === '' || !$this->groupManager->groupExists($group)) {
            throw new ConfigValidationException('Die Gruppe existiert nicht.');
        }
    }
}
