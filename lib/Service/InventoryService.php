<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * Zweck: Liefert das normalisierte read-only Inventar der aktuellen Nextcloud-Instanz.
 *
 * Zusammenspiel:
 * - MatrixBuilder und Adapter verwenden dieselbe Quelle fuer Gruppen, aktivierte Apps,
 *   App-Gruppenbeschraenkungen, Versionen und Installationsquelle.
 *
 * Vertrag:
 * - Anzeigenamen werden deterministisch deutsch geliefert: info.xml-Quelltexte
 *   (z. B. „Activity“) werden ueber die de-L10N der jeweiligen App uebersetzt;
 *   ohne de-Katalogeintrag bleibt der Quelltext erhalten.
 */
class InventoryService {
    public function __construct(
        private IGroupManager $groupManager,
        private IAppManager $appManager,
        private IConfig $systemConfig,
        private ?IFactory $l10nFactory = null
    ) {
    }

    public function groups(): array {
        $groups = [];
        foreach ($this->groupManager->search('', 10000, 0) as $group) {
            $groups[] = $group->getGID();
        }

        $groups = array_values(array_unique(array_map('strval', $groups)));
        sort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        return $groups;
    }

    public function enabledAppIds(): array {
        $apps = array_values(array_unique(array_map('strval', $this->appManager->getEnabledApps())));
        sort($apps, SORT_NATURAL | SORT_FLAG_CASE);

        return $apps;
    }

    public function enabledApps(): array {
        return array_map(fn(string $appId): array => $this->appSummary($appId), $this->enabledAppIds());
    }

    public function appSummary(string $appId): array {
        $info = $this->appInfo($appId);
        $restriction = $this->appRestriction($appId);

        return [
            'app_id' => $appId,
            'display_name' => $this->appDisplayName($appId, (string)($info['name'] ?? $appId)),
            'version' => $this->appVersion($appId, $info),
            'enabled' => true,
            'restricted' => $restriction !== [],
            'groups' => $restriction,
            'source' => $this->appSource($appId),
        ];
    }

    protected function appInfo(string $appId): array {
        return $this->appManager->getAppInfo($appId) ?? [];
    }

    protected function appL10N(string $appId): ?IL10N {
        if ($this->l10nFactory === null) {
            return null;
        }
        try {
            return $this->l10nFactory->get($appId, 'de');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function appDisplayName(string $appId, string $name): string {
        if ($name === '') {
            return $appId;
        }
        $l10n = $this->appL10N($appId);
        if ($l10n === null) {
            return $name;
        }
        try {
            $translated = $l10n->t($name);
        } catch (\Throwable) {
            return $name;
        }

        return $translated !== '' ? $translated : $name;
    }

    public function isAppEnabled(string $appId): bool {
        try {
            return $this->appManager->isEnabledForAnyone($appId);
        } catch (\Throwable) {
            return false;
        }
    }

    public function nextcloudVersion(): string {
        return $this->systemConfig->getSystemValueString('version', 'unknown');
    }

    public function appRestriction(string $appId): array {
        try {
            $groups = $this->appManager->getAppRestriction($appId);
        } catch (\Throwable) {
            return ['?'];
        }

        $groups = array_values(array_unique(array_map('strval', $groups)));
        sort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        return $groups;
    }

    private function appVersion(string $appId, array $info): string {
        try {
            return $this->appManager->getAppVersion($appId);
        } catch (\Throwable) {
            return (string)($info['version'] ?? 'unknown');
        }
    }

    private function appSource(string $appId): string {
        try {
            if ($this->appManager->isShipped($appId)) {
                return 'shipped';
            }

            $path = $this->appManager->getAppPath($appId);
            if (str_contains($path, '/custom_apps/')) {
                return 'custom';
            }

            return 'appstore';
        } catch (\Throwable) {
            return 'unknown';
        }
    }
}
