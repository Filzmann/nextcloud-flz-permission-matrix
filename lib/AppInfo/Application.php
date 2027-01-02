<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\AppInfo;

use OCA\FlzPermissionMatrix\Listener\SuiteViewListener;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;
use OCA\FlzPermissionMatrix\Listener\DemoContentStateChangedListener;
use OCA\FlzPermissionMatrix\Listener\StandaloneNavigationListener;
use OCA\FlzPermissionMatrix\Privacy\PermissionMatrixPersonalDataProviderListener;
use OCA\FlzPermissionMatrix\Privacy\PermissionMatrixProcessingMetadataProviderListener;
use OCA\FlzPermissionMatrix\Privacy\PermissionMatrixRetentionProviderListener;
use OCA\FlzPermissionMatrix\Permission\OwnPermissionProviderListener;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCA\FlzPermissionMatrix\Service\AppGroupWriter;
use OCA\FlzPermissionMatrix\Service\NativeSharingSourceInterface;
use OCA\FlzPermissionMatrix\Service\NextcloudSharingSource;
use OCA\FlzPermissionMatrix\Service\NextcloudPermissionProviderSource;
use OCA\FlzPermissionMatrix\Service\PermissionProviderSourceInterface;
use OCA\FlzPermissionMatrix\Service\ProviderDelegatingWriter;
use OCA\FlzPermissionMatrix\Service\RightWriterRegistry;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\GroupTemporaryAdminAccessManagerPolicy;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\App\IAppManager;
use OC\CapabilitiesManager;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\IGroupManager;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use Throwable;

class Application extends App implements IBootstrap
{
    public const APP_ID = AppId::VALUE;

    public function __construct(array $urlParams = [])
    {
        require_once dirname(__DIR__, 2) . '/vendor/flz-shared/php/vendor/autoload.php';
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void
    {
        $context->registerEventListener(RegisterSuiteViewProvidersEvent::class, SuiteViewListener::class);
        $context->registerCapability(\OCA\FlzPermissionMatrix\Capability\ProductFamilyCapability::class);
        $context->registerEventListener(RegisterPermissionProvidersEvent::class, OwnPermissionProviderListener::class);
        // Standalone-Navigation konsumiert das zentrale SuiteNavigation-Modul aus
        // flz_shared 0.5.0 (Vendor-Bundle); der orgsuite-SuiteMenuCapability-Vertrag
        // wird ausschliesslich ueber die oeffentliche OCP-Capabilities-API gelesen.
        $context->registerService(StandaloneNavigationListener::class, static function ($c): StandaloneNavigationListener {
            try {
                $capabilities = $c->get(CapabilitiesManager::class);
            } catch (Throwable) {
                // Kein aufloesbarer CapabilitiesManager: Listener faellt auf leere Capabilities zurueck.
                $capabilities = null;
            }
            return new StandaloneNavigationListener(
                $c->get(IUserSession::class),
                $c->get(IAppManager::class),
                $c->get(INavigationManager::class),
                $capabilities,
                $c->get(IURLGenerator::class),
                $c->get(IL10N::class),
            );
        });
        $context->registerEventListener(LoadAdditionalEntriesEvent::class, StandaloneNavigationListener::class);
        $context->registerEventListener(RegisterPersonalDataProvidersEvent::class, PermissionMatrixPersonalDataProviderListener::class);
        $context->registerEventListener(RegisterProcessingMetadataProvidersEvent::class, PermissionMatrixProcessingMetadataProviderListener::class);
        $context->registerEventListener(RegisterRetentionProvidersEvent::class, PermissionMatrixRetentionProviderListener::class);
        $context->registerServiceAlias(NativeSharingSourceInterface::class, NextcloudSharingSource::class);
        $context->registerServiceAlias(PermissionProviderSourceInterface::class, NextcloudPermissionProviderSource::class);
        // App-lokaler Admin-Vollzugriff (ADR 0004) kommt aus dem Kategorie-A-Bundle;
        // Tabelle und Manager-Gruppe bleiben app-lokal konfiguriert.
        $context->registerService(DbTemporaryAdminAccessRepository::class, static fn($c): DbTemporaryAdminAccessRepository => new DbTemporaryAdminAccessRepository($c->get(IDBConnection::class), 'flz_pm_admin_access', $c->get(ILockingProvider::class)));
        $context->registerServiceAlias(TemporaryAdminAccessRepositoryInterface::class, DbTemporaryAdminAccessRepository::class);
        $context->registerService(GroupTemporaryAdminAccessManagerPolicy::class, static fn($c): GroupTemporaryAdminAccessManagerPolicy => new GroupTemporaryAdminAccessManagerPolicy($c->get(IGroupManager::class), 'Datenschutzbeauftragte'));
        $context->registerServiceAlias(TemporaryAdminAccessManagerPolicy::class, GroupTemporaryAdminAccessManagerPolicy::class);
        $context->registerServiceAlias(TemporaryAdminAccessChecker::class, TemporaryAdminAccessService::class);
        $context->registerServiceAlias(TemporaryAdminAccessManager::class, TemporaryAdminAccessService::class);
        // Gemeinsamer Demo-Content-Vertrag V1 (DC-01): zentraler Aktiv-/Deaktivierungs-Status wird app-eigen abgebildet.
        $context->registerEventListener(DemoContentStateChangedEvent::class, DemoContentStateChangedListener::class);
        // Writer-Registry (BPM-RIGHT-CHANGE): Auto-Wire kann das Writer-Array nicht
        // aufloesen, daher explizite Registrierung mit dem AppGroupWriter.
        $context->registerService(RightWriterRegistry::class, static fn($c): RightWriterRegistry => new RightWriterRegistry([
            new AppGroupWriter($c->get(IAppConfig::class), $c->get(IGroupManager::class)),
            new ProviderDelegatingWriter($c->get(\OCP\EventDispatcher\IEventDispatcher::class)),
        ]));
    }

    public function boot(IBootContext $context): void
    {
    }
}
