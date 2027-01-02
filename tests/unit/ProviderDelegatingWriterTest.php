<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    class Event {}

    interface IEventDispatcher {
        public function dispatchTyped(object $event): void;
    }
}

namespace OCP {
    interface IDBConnection {
        public function beginTransaction(): void;
        public function commit(): void;
        public function rollBack(): void;
    }
}

namespace {
    use OCA\FlzPermissionMatrix\Db\RightChangeMapper;
    use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
    use OCA\FlzPermissionMatrix\Exception\RightChangeNotSupportedException;
    use OCA\FlzPermissionMatrix\Model\MatrixRow;
    use OCA\FlzPermissionMatrix\Model\Snapshot;
    use OCA\FlzPermissionMatrix\PublicApi\V1\Contract;
    use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandler;
    use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
    use OCA\FlzPermissionMatrix\Service\ProviderDelegatingWriter;
    use OCA\FlzPermissionMatrix\Service\RightChangeService;
    use OCA\FlzPermissionMatrix\Service\RightWriterRegistry;
    use OCP\EventDispatcher\IEventDispatcher;

    final class PdwDispatcher implements IEventDispatcher {
        /** @var list<callable(object): void> */
        public array $listeners = [];
        public int $dispatches = 0;
        public function dispatchTyped(object $event): void {
            $this->dispatches++;
            foreach ($this->listeners as $listener) {
                $listener($event);
            }
        }
    }

    final class PdwHandler implements PermissionChangeHandler {
        /** @var list<array{0:string,1:string,2:string,3:string}> */
        public array $calls = [];
        /** @param list<string> $supportedObjects */
        public function __construct(private string $appId, private array $supportedObjects) {}
        public function descriptor(): PermissionChangeHandlerDescriptor {
            return new PermissionChangeHandlerDescriptor($this->appId, 'Demo-App', Contract::VERSION, ['right-change']);
        }
        public function supports(string $objectType, string $object, string $appId): bool {
            return $appId === $this->appId && in_array($object, $this->supportedObjects, true);
        }
        public function grant(string $object, string $appId, string $group): array {
            $this->calls[] = ['grant', $object, $appId, $group];
            return ['before' => '-', 'after' => 'X'];
        }
        public function revoke(string $object, string $appId, string $group): array {
            $this->calls[] = ['revoke', $object, $appId, $group];
            return ['before' => 'X', 'after' => '-'];
        }
    }

    final class PdwSnapshotMapper extends SnapshotMapper {
        public function __construct(private ?Snapshot $snapshot) {}
        public function latest(): ?Snapshot { return $this->snapshot; }
    }

    final class PdwChangeMapper extends RightChangeMapper {
        /** @var list<array> */
        public array $records = [];
        public function __construct() {}
        public function insert(array $change): void { $this->records[] = $change; }
        public function listBetween(?string $from, ?string $to): array { return $this->records; }
    }

    final class PdwDb implements \OCP\IDBConnection {
        public function beginTransaction(): void {}
        public function commit(): void {}
        public function rollBack(): void {}
    }

    function pdwDispatcherWith(PdwHandler $handler): PdwDispatcher {
        $dispatcher = new PdwDispatcher();
        $dispatcher->listeners[] = static function (object $event) use ($handler): void {
            if ($event instanceof RegisterPermissionChangeHandlersEvent) {
                $event->register($handler);
            }
        };
        return $dispatcher;
    }

    function pdwRow(string $objectType, string $appId, string $object): MatrixRow {
        return new MatrixRow($objectType, $appId, $object, '', 'use', 'NEW', 'provider', 'high', []);
    }

    function pdwAssertSame(mixed $expected, mixed $actual, string $message): void {
        if ($expected !== $actual) {
            fwrite(STDERR, 'FAIL: ' . $message . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true) . PHP_EOL);
            exit(1);
        }
    }

    // Invariante: Detail-Zeilen, die ein App-eigener PermissionChangeHandler abdeckt,
    // werden an die App durchgereicht (grant/revoke mit Vorher/Nachher); Zeilen ohne
    // Handler bleiben read-only und werden strukturiert abgelehnt.

    $handler = new PdwHandler('brsprechstundenbuch', ['brsprechstundenbuch:SprechstundenAccessService']);
    $dispatcher = pdwDispatcherWith($handler);
    $writer = new ProviderDelegatingWriter($dispatcher);
    $registry = new RightWriterRegistry([$writer]);

    $providerRow = pdwRow('Capability', 'brsprechstundenbuch', 'brsprechstundenbuch:SprechstundenAccessService');
    $foreignRow = pdwRow('Capability', 'brstunden', 'brstunden:StundenAccessService');
    $uncoveredRow = pdwRow('Capability', 'brsprechstundenbuch', 'brsprechstundenbuch:AndererService');

    // 1) Handler-Zeile ist schreibbar und grant wird an den Handler delegiert
    pdwAssertSame($writer, $registry->writerFor($providerRow->objectType(), $providerRow->objectName(), $providerRow->appId()), 'Provider-Zeile des Handler-App muss vom delegierenden Writer abgedeckt sein.');
    $result = $writer->grant($providerRow->objectName(), $providerRow->appId(), 'BR');
    pdwAssertSame(['before' => '-', 'after' => 'X'], $result, 'grant muss Vorher/Nachher des Handlers liefern.');
    pdwAssertSame([['grant', 'brsprechstundenbuch:SprechstundenAccessService', 'brsprechstundenbuch', 'BR']], $handler->calls, 'grant muss mit Objekt, App und Gruppe an den Handler gehen.');

    // 2) revoke wird ebenfalls durchgereicht
    $result = $writer->revoke($providerRow->objectName(), $providerRow->appId(), 'BR');
    pdwAssertSame(['before' => 'X', 'after' => '-'], $result, 'revoke muss Vorher/Nachher des Handlers liefern.');
    pdwAssertSame('revoke', $handler->calls[1][0], 'revoke muss als revoke an den Handler gehen.');

    // 3) App ohne Handler und nicht abgedecktes Objekt bleiben read-only
    pdwAssertSame(null, $registry->writerFor($foreignRow->objectType(), $foreignRow->objectName(), $foreignRow->appId()), 'App ohne Handler darf keinen Writer bekommen.');
    pdwAssertSame(null, $registry->writerFor($uncoveredRow->objectType(), $uncoveredRow->objectName(), $uncoveredRow->appId()), 'Nicht abgedecktes Objekt darf keinen Writer bekommen.');

    // 4) Direkter Schreibversuch ohne Handler wird strukturiert abgelehnt
    $thrown = null;
    try {
        $writer->grant($foreignRow->objectName(), $foreignRow->appId(), 'BR');
    } catch (RightChangeNotSupportedException $e) {
        $thrown = $e;
    }
    pdwAssertSame(true, $thrown !== null, 'grant ohne Handler muss RightChangeNotSupportedException werfen.');

    // 5) Event wird nur einmal pro Writer-Instanz dispatcht (writableRowKeys iteriert ueber alle Zeilen)
    $before = $dispatcher->dispatches;
    $registry->writerFor($providerRow->objectType(), $providerRow->objectName(), $providerRow->appId());
    $registry->writerFor($foreignRow->objectType(), $foreignRow->objectName(), $foreignRow->appId());
    pdwAssertSame($before, $dispatcher->dispatches, 'Handler-Discovery darf nur einmal dispatchen.');

    // 6) writableRowKeys umfasst Provider-Zeilen mit Handler (Service-Level)
    $snapshot = new Snapshot('snap-1', '2026-12-29 10:00:00', '34.0.6', ['BR'], [], [$providerRow, $foreignRow]);
    $service = new RightChangeService(new PdwSnapshotMapper($snapshot), $registry, new PdwChangeMapper(), new PdwDb());
    pdwAssertSame([$providerRow->key()], $service->writableRowKeys(), 'writableRowKeys muss die Provider-Zeile mit Handler enthalten.');

    // 7) apply auf Provider-Zeile zeichnet die Änderung revisionssicher auf
    $changes = new PdwChangeMapper();
    $service = new RightChangeService(new PdwSnapshotMapper($snapshot), $registry, $changes, new PdwDb());
    $change = $service->apply($providerRow->key(), 'BR', RightChangeService::ACTION_GRANT, 'dpo-1');
    pdwAssertSame('X', $change['after_value'], 'apply muss den Nachher-Wert des Handlers persistieren.');
    pdwAssertSame(1, count($changes->records), 'Die Änderung muss im Audit-Log landen.');

    echo 'ProviderDelegatingWriterTest passed' . PHP_EOL;
}
