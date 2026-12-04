<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\AppInfo;

use OCA\FlzPermissionMatrix\Listener\StandaloneNavigationListener;
use OCA\FlzPermissionMatrix\Privacy\PermissionMatrixPersonalDataProviderListener;
use OCA\FlzPermissionMatrix\Privacy\PermissionMatrixProcessingMetadataProviderListener;
use OCA\FlzPermissionMatrix\Privacy\PermissionMatrixRetentionProviderListener;
use OCA\FlzPermissionMatrix\Permission\OwnPermissionProviderListener;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCA\FlzPermissionMatrix\Service\NativeSharingSourceInterface;
use OCA\FlzPermissionMatrix\Service\NextcloudSharingSource;
use OCA\FlzPermissionMatrix\Service\NextcloudPermissionProviderSource;
use OCA\FlzPermissionMatrix\Service\PermissionProviderSourceInterface;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\GroupTemporaryAdminAccessManagerPolicy;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\IGroupManager;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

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
        $context->registerEventListener(RegisterPermissionProvidersEvent::class, OwnPermissionProviderListener::class);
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
    }

    public function boot(IBootContext $context): void
    {
    }
}
