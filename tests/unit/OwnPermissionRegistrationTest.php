<?php

declare(strict_types=1);

namespace OCP\AppFramework
{
    class App
    {
        public function __construct(string $appId, array $urlParams = [])
        {
        }
    }
}

namespace OCP\AppFramework\Bootstrap
{
    interface IBootContext {}
    interface IRegistrationContext
    {
    public function registerCapability(string $capability): void;
        public function registerService(string $name, callable $factory): void;
        public function registerEventListener(string $event, string $listener): void;
        public function registerServiceAlias(string $alias, string $service): void;
    }
    interface IBootstrap
    {
        public function register(IRegistrationContext $context): void;
        public function boot(IBootContext $context): void;
    }
}

namespace OCP\EventDispatcher
{
    class Event {}
    interface IEventListener
    {
        public function handle(Event $event): void;
    }
}

namespace
{
    use OCA\FlzPermissionMatrix\AppInfo\Application;
    use OCA\FlzPermissionMatrix\Adapter\PermissionMatrixAccessAdapter;
    use OCA\FlzPermissionMatrix\Permission\OwnPermissionProvider;
    use OCA\FlzPermissionMatrix\Permission\OwnPermissionProviderListener;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
    use OCP\AppFramework\Bootstrap\IRegistrationContext;
    use OCP\EventDispatcher\Event;

    $context = new class implements IRegistrationContext
    {
     public array $capabilities = [];
     public function registerCapability(string $capability): void { $this->capabilities[] = $capability; }
        public array $listeners = [];

        public function registerService(string $name, callable $factory): void
        {
        }

        public function registerEventListener(string $event, string $listener): void
        {
            $this->listeners[$event] = $listener;
        }

        public function registerServiceAlias(string $alias, string $service): void
        {
        }
    };

    (new Application())->register($context);
    assertSameValue(
        OwnPermissionProviderListener::class,
        $context->listeners[RegisterPermissionProvidersEvent::class] ?? null,
        'The public permission inventory must be registered with the native event dispatcher.',
    );
    $inventory = new class extends \OCA\FlzPermissionMatrix\Service\InventoryService
    {
        public function __construct() {}
        public function isAppEnabled(string $appId): bool { return true; }
        public function groups(): array { return ['BR-Synthetic', 'Datenschutzbeauftragte']; }
    };
    $membership = new class extends \OCA\FlzPermissionMatrix\Service\BrMembershipService
    {
        public function __construct() {}
        public function memberGroupId(): ?string { return 'BR-Synthetic'; }
    };
    $provider = new OwnPermissionProvider(new PermissionMatrixAccessAdapter($inventory, $membership));
    $listener = new OwnPermissionProviderListener($provider);
    $event = new RegisterPermissionProvidersEvent();
    $listener->handle($event);
    assertSameValue($provider, $event->providers()['flz_permission_matrix'] ?? null, 'A compatible event must receive the real provider.');
    $listener->handle(new Event());
    assertSameValue(['flz_permission_matrix'], array_keys($event->providers()), 'An unrelated event must not mutate registration.');
    echo 'Own permission registration tests passed' . PHP_EOL;
}
