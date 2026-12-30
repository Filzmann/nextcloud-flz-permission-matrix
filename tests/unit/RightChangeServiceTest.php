<?php

declare(strict_types=1);

namespace OCP {
    interface IAppConfig {
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
    }

    interface IGroup {
        public function getGID(): string;
    }

    interface IGroupManager {
        public function search(string $search, ?int $limit = null, ?int $offset = null): array;
        public function groupExists(string $gid): bool;
    }

    interface IDBConnection {
        public function beginTransaction(): void;
        public function commit(): void;
        public function rollBack(): void;
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Db\RightChangeMapper;
    use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Exception\RightChangeNotSupportedException;
    use OCA\FlzPermissionMatrix\Model\MatrixRow;
    use OCA\FlzPermissionMatrix\Model\Snapshot;
    use OCA\FlzPermissionMatrix\Service\AppGroupWriter;
    use OCA\FlzPermissionMatrix\Service\RightChangeService;
    use OCA\FlzPermissionMatrix\Service\RightWriterRegistry;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class RcsAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string {
            return (string)($this->values[$appId . '/' . $key] ?? $default);
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void {
            $this->values[$appId . '/' . $key] = $value;
        }
    }

    final class RcsGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class RcsGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new RcsGroup($gid), $this->gids));
        }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
    }

    final class RcsChangeMapper extends RightChangeMapper {
        /** @var list<array> */
        public array $records = [];
        public ?array $listArgs = null;
        public function __construct() {}
        public function insert(array $change): void { $this->records[] = $change; }
        public function listBetween(?string $from, ?string $to): array {
            $this->listArgs = ['from' => $from, 'to' => $to];
            return $this->records;
        }
    }

    final class RcsSnapshotMapper extends SnapshotMapper {
        public function __construct(private ?Snapshot $snapshot) {}
        public function latest(): ?Snapshot { return $this->snapshot; }
    }

    final class RcsDb implements \OCP\IDBConnection {
        public int $begun = 0;
        public int $committed = 0;
        public int $rolledBack = 0;
        public function beginTransaction(): void { $this->begun++; }
        public function commit(): void { $this->committed++; }
        public function rollBack(): void { $this->rolledBack++; }
    }

    function rcsRow(string $objectType, string $appId, string $object): MatrixRow {
        return new MatrixRow($objectType, $appId, $object, '', 'use', 'NEW', 'adapter', 'high', []);
    }

    function rcsService(RcsSnapshotMapper $snapshots, RcsChangeMapper $changes, RcsAppConfig $appConfig): RightChangeService {
        $registry = new RightWriterRegistry([new AppGroupWriter($appConfig, new RcsGroupManager(['IT', 'BR']))]);
        return new RightChangeService($snapshots, $registry, $changes, new RcsDb());
    }

    function rcsSnapshot(array $rows): Snapshot {
        return new Snapshot('snap-1', '2026-12-29 10:00:00', '34.0.6', ['IT', 'BR'], [], $rows);
    }

    function rcsAssertThrows(callable $fn, string $class, string $message): void {
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $class) {
                return;
            }
        }
        fwrite(STDERR, "FAIL: {$message} — erwartete {$class} wurde nicht geworfen." . PHP_EOL);
        exit(1);
    }

    $appRow = rcsRow('App', 'myapp', 'Meine App');
    $shareRow = rcsRow('Sharing', 'files_sharing', 'Freigabe');
    $appKey = $appRow->key();
    $shareKey = $shareRow->key();

    // 1) grant auf App-Zeile zeichnet Änderung mit Vorher/Nachher auf
    $appConfig = new RcsAppConfig();
    $appConfig->values['myapp/enabled'] = '["BR"]';
    $changes = new RcsChangeMapper();
    $service = rcsService(new RcsSnapshotMapper(rcsSnapshot([$appRow, $shareRow])), $changes, $appConfig);
    $change = $service->apply($appKey, 'IT', RightChangeService::ACTION_GRANT, 'dpo-1');
    assertSameValue($appKey, $change['row_key'], 'row_key muss übernommen werden.');
    assertSameValue('grant', $change['action'], 'Aktion muss grant sein.');
    assertSameValue('dpo-1', $change['actor'], 'Actor muss gesetzt sein.');
    assertSameValue('["BR"]', $change['before_value'], 'Vorher-Wert muss aus dem Writer kommen.');
    assertSameValue('["BR","IT"]', $change['after_value'], 'Nachher-Wert muss aus dem Writer kommen.');
    assertSameValue(1, count($changes->records), 'Die Änderung muss persistiert werden.');
    assertSameValue('["BR","IT"]', $appConfig->values['myapp/enabled'], 'Der Writer muss die native Ablage ändern.');

    // 2) revoke zeichnet ebenfalls auf
    $change = $service->apply($appKey, 'IT', RightChangeService::ACTION_REVOKE, 'dpo-1');
    assertSameValue('revoke', $change['action'], 'Aktion muss revoke sein.');
    assertSameValue('["BR"]', $change['after_value'], 'Revoke muss die Gruppe entfernen.');
    assertSameValue(2, count($changes->records), 'Zweite Änderung muss persistiert werden.');

    // 3) Zeile ohne Writer wird strukturiert abgelehnt, nichts persistiert
    $before = count($changes->records);
    rcsAssertThrows(static fn() => $service->apply($shareKey, 'IT', RightChangeService::ACTION_GRANT, 'dpo-1'), RightChangeNotSupportedException::class, 'Zeile ohne Writer muss abgelehnt werden.');
    assertSameValue($before, count($changes->records), 'Ablehnung darf nichts persistieren.');

    // 4) unbekannte und ungültige row_keys werden abgelehnt
    rcsAssertThrows(static fn() => $service->apply('0000000000000000000000000000000000000000', 'IT', 'grant', 'dpo-1'), ConfigValidationException::class, 'Unbekannte Zeile muss abgelehnt werden.');
    rcsAssertThrows(static fn() => $service->apply('../etc', 'IT', 'grant', 'dpo-1'), ConfigValidationException::class, 'Ungültiger row_key muss abgelehnt werden.');

    // 5) ungültige Aktion und leere Gruppe werden abgelehnt
    rcsAssertThrows(static fn() => $service->apply($appKey, 'IT', 'delete', 'dpo-1'), ConfigValidationException::class, 'Ungültige Aktion muss abgelehnt werden.');
    rcsAssertThrows(static fn() => $service->apply($appKey, ' ', 'grant', 'dpo-1'), ConfigValidationException::class, 'Leere Gruppe muss abgelehnt werden.');

    // 6) list reicht Zeitraum an den Mapper durch
    $service->list('2026-12-01', '2026-12-31');
    assertSameValue(['from' => '2026-12-01', 'to' => '2026-12-31'], $changes->listArgs, 'Zeitraum muss an den Mapper gehen.');

    // 7) writableRowKeys liefert nur Zeilen mit Writer
    assertSameValue([$appKey], $service->writableRowKeys(), 'Nur App-Zeilen sind schreibbar.');

    // 8) ohne Snapshot ist nichts schreibbar und keine Zeile bekannt
    $serviceNoSnap = rcsService(new RcsSnapshotMapper(null), new RcsChangeMapper(), new RcsAppConfig());
    assertSameValue([], $serviceNoSnap->writableRowKeys(), 'Ohne Snapshot keine schreibbaren Zeilen.');
    rcsAssertThrows(static fn() => $serviceNoSnap->apply($appKey, 'IT', 'grant', 'dpo-1'), ConfigValidationException::class, 'Ohne Snapshot ist die Zeile unbekannt.');

    // 9) Transaktionsschutz: Writer + Audit-Insert laufen atomar in einer DB-Transaktion
    final class RcsThrowingChangeMapper extends RightChangeMapper {
        public function __construct() {}
        public function insert(array $change): void { throw new \RuntimeException('simulierter DB-Fehler'); }
        public function listBetween(?string $from, ?string $to): array { return []; }
    }

    // 9a) Erfolg: beginTransaction + commit, kein rollBack, Änderung persistiert
    $db = new RcsDb();
    $appConfig2 = new RcsAppConfig();
    $appConfig2->values['myapp/enabled'] = '["BR"]';
    $changes2 = new RcsChangeMapper();
    $registry2 = new RightWriterRegistry([new AppGroupWriter($appConfig2, new RcsGroupManager(['IT', 'BR']))]);
    $service2 = new RightChangeService(new RcsSnapshotMapper(rcsSnapshot([$appRow])), $registry2, $changes2, $db);
    $service2->apply($appKey, 'IT', RightChangeService::ACTION_GRANT, 'dpo-1');
    assertSameValue(1, $db->begun, 'apply muss eine Transaktion starten.');
    assertSameValue(1, $db->committed, 'Erfolgreiche apply muss committen.');
    assertSameValue(0, $db->rolledBack, 'Erfolgreiche apply darf nicht rollen.');
    assertSameValue(1, count($changes2->records), 'Erfolgreiche Änderung muss persistiert sein.');

    // 9b) Fehler beim Audit-Insert: rollBack, kein commit, Exception propagiert, nichts persistiert
    $db2 = new RcsDb();
    $appConfig3 = new RcsAppConfig();
    $appConfig3->values['myapp/enabled'] = '["BR"]';
    $registry3 = new RightWriterRegistry([new AppGroupWriter($appConfig3, new RcsGroupManager(['IT', 'BR']))]);
    $service3 = new RightChangeService(new RcsSnapshotMapper(rcsSnapshot([$appRow])), $registry3, new RcsThrowingChangeMapper(), $db2);
    rcsAssertThrows(static fn() => $service3->apply($appKey, 'IT', RightChangeService::ACTION_GRANT, 'dpo-1'), \RuntimeException::class, 'DB-Fehler beim Audit-Insert muss durchgereicht werden.');
    assertSameValue(1, $db2->begun, 'apply muss auch im Fehlerfall eine Transaktion gestartet haben.');
    assertSameValue(0, $db2->committed, 'Fehlerhafter apply darf nicht committen.');
    assertSameValue(1, $db2->rolledBack, 'Fehlerhafter apply muss rollBack ausfuehren (Writer-Aenderung wird rueckgaengig).');
}
