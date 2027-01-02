<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Exception\RightChangeNotSupportedException;
use OCA\FlzPermissionMatrix\PublicApi\V1\DetailedPermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Throwable;

/**
 * Durchreichung von Detail-Rechten an die liefernde App (BPM-RIGHT-CHANGE).
 *
 * Vertrag:
 * - supports() ist true, wenn die App der Zeile einen PermissionChangeHandler
 *   registriert hat und dieser die konkrete Zeile abdeckt; alle anderen Zeilen
 *   bleiben read-only.
 * - grant()/revoke() delegieren an den Handler der App; ohne Handler wird
 *   strukturiert abgelehnt (kein stillschweigender No-Op).
 * - Die Handler-Discovery dispatcht das Registrierungs-Event genau einmal pro
 *   Writer-Instanz (writableRowKeys() prüft jede Matrixzeile einzeln).
 */
final class ProviderDelegatingWriter implements RightWriterInterface {
    private ?RegisterPermissionChangeHandlersEvent $event = null;
    private bool $discoveryFailed = false;

    public function __construct(private IEventDispatcher $dispatcher) {}

    public function supports(string $objectType, string $object, string $appId): bool {
        return $this->handlerFor($objectType, $object, $appId) !== null;
    }

    public function grant(string $object, string $appId, string $group, string $objectType = '', string $permissionType = ''): array {
        $handler = $this->handlerByAppId($appId);
        if ($handler === null) {
            throw new RightChangeNotSupportedException('Für diese Zeile ist kein App-Handler registriert.');
        }
        if ($handler instanceof DetailedPermissionChangeHandler) {
            return $handler->grantDetailed($objectType, $object, $permissionType, $appId, $group);
        }
        return $handler->grant($object, $appId, $group);
    }

    public function revoke(string $object, string $appId, string $group, string $objectType = '', string $permissionType = ''): array {
        $handler = $this->handlerByAppId($appId);
        if ($handler === null) {
            throw new RightChangeNotSupportedException('Für diese Zeile ist kein App-Handler registriert.');
        }
        if ($handler instanceof DetailedPermissionChangeHandler) {
            return $handler->revokeDetailed($objectType, $object, $permissionType, $appId, $group);
        }
        return $handler->revoke($object, $appId, $group);
    }

    private function handlerFor(string $objectType, string $object, string $appId): ?PermissionChangeHandler {
        $handler = $this->handlerByAppId($appId);
        if ($handler === null) {
            return null;
        }
        try {
            return $handler->supports($objectType, $object, $appId) ? $handler : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function handlerByAppId(string $appId): ?PermissionChangeHandler {
        $this->discover();
        return $this->event?->handlers()[$appId] ?? null;
    }

    private function discover(): void {
        if ($this->event !== null || $this->discoveryFailed) {
            return;
        }
        $event = new RegisterPermissionChangeHandlersEvent();
        try {
            $this->dispatcher->dispatchTyped($event);
            $this->event = $event;
        } catch (Throwable) {
            $this->discoveryFailed = true;
        }
    }
}
