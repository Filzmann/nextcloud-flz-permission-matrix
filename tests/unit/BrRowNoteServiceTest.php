<?php

declare(strict_types=1);

namespace OCP {
    interface IAppConfig {
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Model\MatrixRow;
    use OCA\FlzPermissionMatrix\Model\Snapshot;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\BrRowNoteService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCP\IAppConfig;

    final class BnAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string {
            return (string)($this->values[$appId . '/' . $key] ?? $default);
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void {
            $this->values[$appId . '/' . $key] = $value;
        }
    }

    final class BnSnapshotMapper extends SnapshotMapper {
        public function __construct(private ?Snapshot $snapshot) {}
        public function latest(): ?Snapshot { return $this->snapshot; }
    }

    final class BnAuditLog extends AuditLogService {
        /** @var list<array> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action, 'snapshot' => $snapshotId, 'details' => $details];
        }
    }

    function bnRow(string $objectType, string $appId, string $object): MatrixRow {
        return new MatrixRow($objectType, $appId, $object, '', 'use', 'NOT_APPROVED', 'adapter', 'high', []);
    }

    function ok(bool $cond, string $message): void {
        if (!$cond) {
            fwrite(STDERR, "FAIL: {$message}" . PHP_EOL);
            exit(1);
        }
    }

    $row = bnRow('App', 'myapp', 'Meine App');
    $snapshot = new Snapshot('snap-1', '2026-12-29 10:00:00', '34.0.6', ['BR'], [], [$row]);
    $config = new BnAppConfig();
    $audit = new BnAuditLog();
    $service = new BrRowNoteService(new ConfigService($config), new BnSnapshotMapper($snapshot), $audit);

    ok($service->all() === [], 'Initial sind keine BR-Notizen vorhanden.');

    // --- 1) set legt eine BR-Notiz an (getrennt von DPO-Notizen), auditiert ---
    $notes = $service->set($row->key(), 'Klärungsbedarf: gilt das für alle BR-Mitglieder?', 'br-user');
    ok(isset($notes[$row->key()]) && $notes[$row->key()]['note'] === 'Klärungsbedarf: gilt das für alle BR-Mitglieder?', 'BR-Notiz wird persistiert.');
    ok($notes[$row->key()]['updated_by'] === 'br-user', 'Autor wird gespeichert.');
    ok(($audit->records[0]['action'] ?? '') === 'row.br_note', 'BR-Notiz wird auditiert.');
    ok(($audit->records[0]['details']['row_key'] ?? null) === $row->key(), 'Audit-Details enthalten die row_key.');

    // --- 2) leerer Text löscht die Notiz (idempotent) ---
    $notes = $service->set($row->key(), '   ', 'br-user');
    ok(!isset($notes[$row->key()]), 'Whitespace-only löscht die BR-Notiz.');
    $service->set($row->key(), 'Nochmal', 'br-user');
    ok($service->delete($row->key()) === true, 'delete liefert true bei vorhandener Notiz.');
    ok($service->all() === [], 'Nach delete ist die Ablage leer.');
    ok($service->delete($row->key()) === false, 'Löschen ohne vorhandene Notiz ist idempotent (false).');

    // --- 3) Validierung: ungültiger und unbekannter row_key ---
    $thrown = false;
    try {
        $service->set('kein-schluessel', 'x', 'br-user');
    } catch (ConfigValidationException $e) {
        $thrown = true;
    }
    ok($thrown, 'Ungültiger row_key wird abgelehnt.');
    $thrown = false;
    try {
        $service->set(str_repeat('b', 40), 'x', 'br-user');
    } catch (ConfigValidationException $e) {
        $thrown = true;
    }
    ok($thrown, 'Unbekannte (wohlgeformte) Matrixzeile wird abgelehnt.');
    $thrown = false;
    try {
        $service->set($row->key(), str_repeat('x', 2001), 'br-user');
    } catch (ConfigValidationException $e) {
        $thrown = true;
    }
    ok($thrown, 'Zu lange Notiz (>2000 Zeichen) wird abgelehnt.');
    ok($service->all() === [], 'Nach abgelehnten Aufrufen bleibt die Ablage leer.');

    echo "BrRowNoteServiceTest passed" . PHP_EOL;
}
