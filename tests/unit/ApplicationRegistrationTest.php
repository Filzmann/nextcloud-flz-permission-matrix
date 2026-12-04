<?php

declare(strict_types=1);

namespace OCP\AppFramework {
    class App { public function __construct(string $appId, array $urlParams = []) {} }
}
namespace OCP\AppFramework\Bootstrap {
    interface IBootstrap {}
    interface IBootContext {}
    interface IRegistrationContext {
        public function registerService(string $name, callable $factory): void;
        public function registerServiceAlias(string $alias, string $target): void;
        public function registerEventListener(string $event, string $listener): void;
    }
}
namespace OCP {
    interface IDBConnection {}
    interface IGroupManager {}
}
namespace OCP\Lock {
    if (!interface_exists(ILockingProvider::class)) {
        interface ILockingProvider {
            public const LOCK_SHARED = 1;
            public const LOCK_EXCLUSIVE = 2;
            public function isLocked(string $path, int $type): bool;
            public function acquireLock(string $path, int $type, ?string $readablePath = null): void;
            public function releaseLock(string $path, int $type): void;
            public function changeLock(string $path, int $targetType): void;
            public function releaseAll(): void;
        }
    }
    if (!class_exists(LockedException::class)) {
        class LockedException extends \Exception {}
    }
}

namespace {
    use OCA\FlzPermissionMatrix\AppInfo\Application;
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
    use OCP\AppFramework\Bootstrap\IRegistrationContext;

    $context = new class implements IRegistrationContext {
        public array $services = [];
        public array $aliases = [];
        public array $listeners = [];

        public function registerService(string $name, callable $factory): void {
            $this->services[$name] = $factory;
        }

        public function registerServiceAlias(string $alias, string $target): void {
            $this->aliases[$alias] = $target;
        }

        public function registerEventListener(string $event, string $listener): void {
            $this->listeners[$event] = $listener;
        }
    };

    (new Application())->register($context);

    assertSameValue(
        NextcloudSharingSource::class,
        $context->aliases[NativeSharingSourceInterface::class] ?? null,
        'The narrow read-only source contract must resolve to the native Nextcloud implementation.'
    );
    assertSameValue(
        NextcloudPermissionProviderSource::class,
        $context->aliases[PermissionProviderSourceInterface::class] ?? null,
        'The optional V1 permission provider event must be discovered through one cached source.'
    );
    assertSameValue(
        DbTemporaryAdminAccessRepository::class,
        $context->aliases[TemporaryAdminAccessRepositoryInterface::class] ?? null,
        'The AdminAccess repository contract must resolve to the bundled DB repository.'
    );
    assertSameValue(
        GroupTemporaryAdminAccessManagerPolicy::class,
        $context->aliases[TemporaryAdminAccessManagerPolicy::class] ?? null,
        'The AdminAccess manager policy contract must resolve to the bundled group policy.'
    );
    assertSameValue(
        TemporaryAdminAccessService::class,
        $context->aliases[TemporaryAdminAccessChecker::class] ?? null,
        'The read-only AdminAccess checker must resolve to the bundled service.'
    );
    assertSameValue(
        TemporaryAdminAccessService::class,
        $context->aliases[TemporaryAdminAccessManager::class] ?? null,
        'The AdminAccess manager must resolve to the bundled service.'
    );
    assertSameValue(
        \OCA\FlzPermissionMatrix\Listener\StandaloneNavigationListener::class,
        $context->listeners[\OCP\Navigation\Events\LoadAdditionalEntriesEvent::class] ?? null,
        'The standalone app must register its own native navigation entry.'
    );
    assertSameValue(
        \OCA\FlzPermissionMatrix\Privacy\PermissionMatrixPersonalDataProviderListener::class,
        $context->listeners[\OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent::class] ?? null,
        'The app must register its optional V1 privacy provider lazily.'
    );
    assertSameValue(
        \OCA\FlzPermissionMatrix\Privacy\PermissionMatrixRetentionProviderListener::class,
        $context->listeners[\OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent::class] ?? null,
        'The app must register its optional V1 retention preview provider lazily.'
    );
    assertSameValue(
        \OCA\FlzPermissionMatrix\Privacy\PermissionMatrixProcessingMetadataProviderListener::class,
        $context->listeners[\OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent::class] ?? null,
        'The app must register its optional V1 processing metadata provider lazily.'
    );

    // Die app-lokalen AdminAccess- factories müssen Tabelle und Manager-Gruppe konfigurieren.
    $container = new class {
        public function get(string $class): mixed {
            return match ($class) {
                \OCP\IDBConnection::class => new class implements \OCP\IDBConnection {},
                \OCP\IGroupManager::class => new class implements \OCP\IGroupManager {},
                \OCP\Lock\ILockingProvider::class => new class implements \OCP\Lock\ILockingProvider {
                    public function isLocked(string $path, int $type): bool { return false; }
                    public function acquireLock(string $path, int $type, ?string $readablePath = null): void {}
                    public function releaseLock(string $path, int $type): void {}
                    public function changeLock(string $path, int $targetType): void {}
                    public function releaseAll(): void {}
                },
                default => throw new RuntimeException('unknown service: ' . $class),
            };
        }
    };
    $repositoryFactory = $context->services[DbTemporaryAdminAccessRepository::class] ?? null;
    assertSameValue(true, is_callable($repositoryFactory), 'The bundled DB repository must be registered as a service factory.');
    $repository = $repositoryFactory($container);
    assertSameValue(true, $repository instanceof DbTemporaryAdminAccessRepository, 'The repository factory must build the bundled DB repository.');
    $tableProperty = new ReflectionProperty(DbTemporaryAdminAccessRepository::class, 'tableName');
    assertSameValue('flz_pm_admin_access', $tableProperty->getValue($repository), 'The AdminAccess table must stay app-local configured.');
    $lockingProperty = new ReflectionProperty(DbTemporaryAdminAccessRepository::class, 'locking');
    assertSameValue(true, $lockingProperty->getValue($repository) instanceof \OCP\Lock\ILockingProvider, 'The repository must be wired with the native locking provider to serialize concurrent grant writes.');
    $policyFactory = $context->services[GroupTemporaryAdminAccessManagerPolicy::class] ?? null;
    assertSameValue(true, is_callable($policyFactory), 'The bundled group policy must be registered as a service factory.');
    $policy = $policyFactory($container);
    assertSameValue(true, $policy instanceof GroupTemporaryAdminAccessManagerPolicy, 'The policy factory must build the bundled group policy.');
    $groupProperty = new ReflectionProperty(GroupTemporaryAdminAccessManagerPolicy::class, 'groupName');
    assertSameValue('Datenschutzbeauftragte', $groupProperty->getValue($policy), 'The grant manager group must stay Datenschutzbeauftragte.');

    echo 'Application registration tests passed' . PHP_EOL;
}
