<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace OCA\FlzPermissionMatrix\Service {
    class PermissionMatrixDemoPackService {
            /** @var list<bool> */
            public array $setActiveCalls = [];
            public function setActive(bool $active): void { $this->setActiveCalls[] = $active; }
    }
}

namespace {
    use OCA\FlzPermissionMatrix\Listener\DemoContentStateChangedListener;
    use OCA\FlzPermissionMatrix\Service\PermissionMatrixDemoPackService;
    use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
    use OCP\EventDispatcher\Event;

    $pack = new PermissionMatrixDemoPackService();
    $listener = new DemoContentStateChangedListener($pack);

    $listener->handle(new DemoContentStateChangedEvent(true));
    $listener->handle(new DemoContentStateChangedEvent(false));
    if ($pack->setActiveCalls !== [true, false]) {
        throw new RuntimeException('Der Listener muss den Event-Zustand 1:1 auf setActive() des app-eigenen Packs abbilden.');
    }

    $listener->handle(new Event());
    if (count($pack->setActiveCalls) !== 2) {
        throw new RuntimeException('Fremde Events duerfen den Demo-Content-Status nicht veraendern.');
    }

    echo 'DemoContentStateChangedListener tests passed' . PHP_EOL;
}
