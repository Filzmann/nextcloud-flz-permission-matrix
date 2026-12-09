<?php

declare(strict_types=1);

namespace OCP {
    interface IL10N { public function t(string $text, array $parameters = []): string; }
}

namespace {
    use OCA\FlzPermissionMatrix\Service\InventoryService;
    use OCP\IL10N;

    /**
     * Fake im Repo-Stil (leerer Konstruktor, schmale Seams) fuer die deterministische
     * deutsche App-Namens-Auflösung.
     */
    class InventoryNameFake extends InventoryService {
        public function __construct(private array $deMap, private array $info) {}

        protected function appInfo(string $appId): array {
            return $this->info;
        }

        protected function appL10N(string $appId): ?IL10N {
            $map = $this->deMap;
            return new class($map) implements IL10N {
                public function __construct(private array $map) {}
                public function t(string $text, array $parameters = []): string {
                    return $this->map[$text] ?? $text;
                }
            };
        }

        public function exposeAppSummary(string $appId): array {
            return $this->appSummary($appId);
        }
    }

    class InventoryNoL10NFake extends InventoryService {
        public function __construct(private array $info) {}

        protected function appInfo(string $appId): array {
            return $this->info;
        }

        protected function appL10N(string $appId): ?IL10N {
            return null;
        }

        public function exposeAppSummary(string $appId): array {
            return $this->appSummary($appId);
        }
    }

    // info.xml-Quelltext wird ueber die de-L10N der App uebersetzt
    $fake = new InventoryNameFake(['Activity' => 'Aktivität'], ['name' => 'Activity', 'version' => '8.0.0']);
    $summary = $fake->exposeAppSummary('activity');
    assertSameValue('Aktivität', $summary['display_name'], 'app name should be localized via the app de-l10n');
    assertSameValue('activity', $summary['app_id'], 'app id stays stable');

    // ohne de-Katalogeintrag bleibt der Quelltext erhalten
    $fake = new InventoryNameFake([], ['name' => 'Deck', 'version' => '1.0']);
    assertSameValue('Deck', $fake->exposeAppSummary('deck')['display_name'], 'untranslated names fall back to the source text');

    // fehlende L10N (z. B. Test ohne Factory) bleibt roh
    $noL10n = new InventoryNoL10NFake(['name' => 'Activity', 'version' => '8.0.0']);
    assertSameValue('Activity', $noL10n->exposeAppSummary('activity')['display_name'], 'without l10n the raw name is kept');

    // leerer Name faellt auf die App-ID zurueck
    $fake = new InventoryNameFake([], ['name' => '', 'version' => '1.0']);
    assertSameValue('deck', $fake->exposeAppSummary('deck')['display_name'], 'empty name falls back to app id');

    echo 'Inventory service tests passed' . PHP_EOL;
}
