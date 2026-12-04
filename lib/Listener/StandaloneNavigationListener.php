<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Listener;

use OCA\FlzPermissionMatrix\AppInfo\AppId;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\SuiteNavigation\StandaloneNavigationListener as SuiteStandaloneNavigationListener;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\SuiteNavigation\SuiteMenuReader;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapabilitiesManager;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * Dünne app-spezifische Subklasse des Kategorie-A-Moduls SuiteNavigation aus
 * dem gebündelten flz_shared 0.5.0 (Vendor-Autoloader). Die Consumer-Regel
 * des öffentlichen orgsuite-SuiteMenuCapability-Vertrags (Fallback-Regel
 * Simon 2026-12-01) liegt zentral im Vendor-Modul: eigener Hauptnavigationseintrag
 * nur, wenn orgsuite nicht aktiviert ist, das Suite-Menü deaktiviert ist
 * (menu_enabled === false) oder die eigene App-ID fehlt in menu_apps der
 * eigenen Suite. Der Capability-Vertrag wird ausschließlich über die
 * öffentliche OCP-Capabilities-API (Vendor SuiteMenuReader auf
 * ICapabilitiesManager) gelesen. App-lokal bleiben nur App-ID, Suite und der
 * Eintrag selbst. Navigation erteilt keine Rechte; die serverseitige
 * View-Prüfung (AccessService) bleibt alleinige Autorität.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
final class StandaloneNavigationListener extends SuiteStandaloneNavigationListener {
    private const SUITE = 'flz';
    private const ORDER = 85;

    public function __construct(
        IUserSession $userSession,
        IAppManager $appManager,
        INavigationManager $navigation,
        ?ICapabilitiesManager $capabilities,
        private IURLGenerator $url,
        private IL10N $l10n,
    ) {
        parent::__construct(
            $userSession,
            $appManager,
            $navigation,
            new SuiteMenuReader($capabilities ?? self::emptyCapabilitiesManager()),
            AppId::VALUE,
            self::SUITE,
            fn (): array => [
                'id' => AppId::VALUE,
                'type' => INavigationManager::TYPE_APPS,
                'app' => AppId::VALUE,
                'href' => $this->url->linkToRoute(AppId::VALUE . '.page.index'),
                'icon' => $this->url->imagePath(AppId::VALUE, 'app.svg'),
                'name' => $this->l10n->t('Berechtigungsmatrix'),
                'order' => self::ORDER,
            ],
        );
    }

    /**
     * Fallback ohne auflösbarem CapabilitiesManager: leere Capabilities, damit
     * SuiteMenuReader null liefert (bisheriges defensives Verhalten bei
     * fehlerhafter Capability: kein eigener Eintrag bei aktiver OrgSuite).
     */
    private static function emptyCapabilitiesManager(): ICapabilitiesManager {
        return new class implements ICapabilitiesManager {
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(): array {
                return [];
            }
        };
    }
}
