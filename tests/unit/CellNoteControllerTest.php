<?php

declare(strict_types=1);

namespace OCP {
    interface IRequest {
        public function getParams(): array;
    }

    interface IL10N {
        public function t(string $text, array $parameters = []): string;
    }
}

namespace OCP\AppFramework {
    class Http {
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
        public const STATUS_INTERNAL_SERVER_ERROR = 500;
    }

    class Controller {
        public function __construct(string $appName, protected \OCP\IRequest $request) {
        }
    }
}

namespace OCP\AppFramework\Http {
    class DataResponse {
        public function __construct(private mixed $data = [], private int $status = 200) {
        }
        public function getData(): mixed { return $this->data; }
        public function getStatus(): int { return $this->status; }
    }
}

namespace OCP\AppFramework\Http\Attribute {
    #[\Attribute(\Attribute::TARGET_METHOD)] class NoAdminRequired {}
    #[\Attribute(\Attribute::TARGET_METHOD)] class NoCSRFRequired {}
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application {
        public const APP_ID = 'flz_permission_matrix';
    }
}

namespace Psr\Log {
    interface LoggerInterface {
        public function emergency($message, array $context = []): void;
        public function alert($message, array $context = []): void;
        public function critical($message, array $context = []): void;
        public function error($message, array $context = []): void;
        public function warning($message, array $context = []): void;
        public function notice($message, array $context = []): void;
        public function info($message, array $context = []): void;
        public function debug($message, array $context = []): void;
        public function log($level, $message, array $context = []): void;
    }
}

namespace {
    use OCA\FlzPermissionMatrix\Controller\CellNoteController;
    use OCA\FlzPermissionMatrix\Db\CellNoteMapper;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\CellNoteService;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    final class CellCtlRequest implements IRequest {
        public function __construct(private array $params) {}
        public function getParams(): array { return $this->params; }
    }

    final class CellCtlAccess extends AccessService {
        public function __construct(public bool $allowed) {}
        public function assertCanManage(): void {
            if (!$this->allowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
        public function currentUserId(): string { return 'dpo-1'; }
    }

    final class CellCtlMapper extends CellNoteMapper {
        /** @var array<string,array{note:string,updated_by:string,updated_at:string}> */
        public array $rows = [];
        public function __construct() {}
        public function findByRowKey(string $rowKey): ?array { return $this->rows[$rowKey] ?? null; }
        public function upsert(string $rowKey, string $note, string $userId): void {
            $this->rows[$rowKey] = ['note' => $note, 'updated_by' => $userId, 'updated_at' => '2026-12-28T12:00:00+00:00'];
        }
        public function deleteByRowKey(string $rowKey): bool {
            if (!isset($this->rows[$rowKey])) return false;
            unset($this->rows[$rowKey]);
            return true;
        }
        /** @return array<string,array{note:string,updated_by:string,updated_at:string}> */
        public function all(): array { return $this->rows; }
    }

    final class CellCtlAudit extends AuditLogService {
        /** @var array<int,array{action:string,details:array}> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action, 'details' => $details];
        }
    }

    final class CellCtlLogger implements LoggerInterface {
        public array $errors = [];
        public function emergency($message, array $context = []): void {}
        public function alert($message, array $context = []): void {}
        public function critical($message, array $context = []): void {}
        public function error($message, array $context = []): void { $this->errors[] = $message; }
        public function warning($message, array $context = []): void {}
        public function notice($message, array $context = []): void {}
        public function info($message, array $context = []): void {}
        public function debug($message, array $context = []): void {}
        public function log($level, $message, array $context = []): void {}
    }

    const CELL_KEY = '29ccc48b2a879d0c97e7132401c773e1befc64cc';

    function cellCtlController(array $params, bool $allowed, CellCtlMapper $mapper, ?CellCtlAudit &$audit = null): CellNoteController {
        $audit = new CellCtlAudit();

        return new CellNoteController(
            new CellCtlRequest($params),
            new CellCtlAccess($allowed),
            new CellNoteService($mapper),
            $audit,
            new CellCtlLogger(),
            null,
            new AdminWriteService(),
        );
    }

    // 1) GET ohne Manage-Recht -> 403, Audit denied
    $mapper = new CellCtlMapper();
    $controller = cellCtlController([], false, $mapper, $audit);
    $response = $controller->get();
    assertSameValue(403, $response->getStatus(), 'GET ohne Manage-Recht muss 403 liefern.');
    assertSameValue('api.cell_notes.get.denied', $audit->records[0]['action'], 'Deny muss als api.cell_notes.get.denied auditiert werden.');

    // 2) GET mit Manage-Recht -> 200 mit leeren Notizen
    $mapper = new CellCtlMapper();
    $controller = cellCtlController([], true, $mapper, $audit);
    $response = $controller->get();
    assertSameValue(200, $response->getStatus(), 'GET mit Manage-Recht muss 200 liefern.');
    assertSameValue(['ok' => true, 'notes' => []], $response->getData(), 'GET muss ok=true und die Notizen liefern.');

    // 3) POST save ohne Opt-in -> 400, keine Änderung
    $mapper = new CellCtlMapper();
    $controller = cellCtlController(['row_key' => CELL_KEY, 'note' => 'Bitte prüfen.'], true, $mapper, $audit);
    $response = $controller->save();
    assertSameValue(400, $response->getStatus(), 'POST ohne opt_in muss 400 liefern.');
    assertSameValue('api.cell_note.save.opt_in_missing', $audit->records[0]['action'], 'Fehlendes Opt-in muss auditiert werden.');
    assertSameValue([], $mapper->rows, 'Ohne Opt-in darf keine Notiz gespeichert werden.');

    // 4) POST save mit opt_in -> 200, Notiz gespeichert + auditiert mit Alt/Neu
    $mapper = new CellCtlMapper();
    $controller = cellCtlController(['row_key' => CELL_KEY, 'note' => 'Bitte prüfen.', 'opt_in' => 'true'], true, $mapper, $audit);
    $response = $controller->save();
    assertSameValue(200, $response->getStatus(), 'POST save mit opt_in muss 200 liefern.');
    $data = $response->getData();
    assertSameValue('Bitte prüfen.', $data['notes'][CELL_KEY]['note'], 'Gespeicherte Notiz muss in der Antwort stehen.');
    assertSameValue('dpo-1', $data['notes'][CELL_KEY]['updated_by'], 'updated_by muss der aktuelle Benutzer sein.');
    $saveRecords = array_values(array_filter($audit->records, static fn(array $r): bool => $r['action'] === 'api.cell_note.save'));
    assertSameValue(1, count($saveRecords), 'Erfolgreicher Save muss genau einmal als api.cell_note.save auditiert werden.');
    assertSameValue('cell_note', $saveRecords[0]['details']['domain'], 'Audit-Details müssen die Domäne cell_note führen.');

    // 5) POST save mit ungültigem row_key und opt_in -> 400 rejected, keine Änderung
    $mapper = new CellCtlMapper();
    $controller = cellCtlController(['row_key' => '../etc', 'note' => 'x', 'opt_in' => true], true, $mapper, $audit);
    $response = $controller->save();
    assertSameValue(400, $response->getStatus(), 'Ungültiger row_key muss 400 liefern.');
    assertSameValue('api.cell_note.save.rejected', $audit->records[0]['action'], 'Rejected muss auditiert werden.');
    assertSameValue([], $mapper->rows, 'Nach rejected darf nichts gespeichert sein.');

    // 6) POST save ohne Manage-Recht -> 403, keine Änderung
    $mapper = new CellCtlMapper();
    $controller = cellCtlController(['row_key' => CELL_KEY, 'note' => 'x', 'opt_in' => 'true'], false, $mapper, $audit);
    $response = $controller->save();
    assertSameValue(403, $response->getStatus(), 'POST ohne Manage-Recht muss 403 liefern.');
    assertSameValue([], $mapper->rows, 'Deny darf keine Notiz speichern.');

    // 7) DELETE ohne Opt-in -> 400, vorhandene Notiz bleibt
    $mapper = new CellCtlMapper();
    $mapper->upsert(CELL_KEY, 'tmp', 'dpo-1');
    $controller = cellCtlController([], true, $mapper, $audit);
    $response = $controller->delete(CELL_KEY);
    assertSameValue(400, $response->getStatus(), 'DELETE ohne opt_in muss 400 liefern.');
    assertSameValue('api.cell_note.delete.opt_in_missing', $audit->records[0]['action'], 'Fehlendes Opt-in muss auditiert werden.');
    assertSameValue(true, isset($mapper->rows[CELL_KEY]), 'Ohne Opt-in darf die Notiz nicht gelöscht werden.');

    // 8) DELETE mit opt_in -> 200, Notiz entfernt, deleted=true
    $mapper = new CellCtlMapper();
    $mapper->upsert(CELL_KEY, 'tmp', 'dpo-1');
    $controller = cellCtlController(['opt_in' => 'true'], true, $mapper, $audit);
    $response = $controller->delete(CELL_KEY);
    assertSameValue(200, $response->getStatus(), 'DELETE mit opt_in muss 200 liefern.');
    $data = $response->getData();
    assertSameValue(true, $data['deleted'], 'Vorhandene Notiz muss als gelöscht gemeldet werden.');
    assertSameValue([], $data['notes'], 'Nach dem Löschen muss die Menge leer sein.');
    assertSameValue(false, isset($mapper->rows[CELL_KEY]), 'Notiz muss physisch entfernt sein.');

    // 9) DELETE ohne Manage-Recht -> 403, Notiz bleibt
    $mapper = new CellCtlMapper();
    $mapper->upsert(CELL_KEY, 'tmp', 'dpo-1');
    $controller = cellCtlController(['opt_in' => 'true'], false, $mapper, $audit);
    $response = $controller->delete(CELL_KEY);
    assertSameValue(403, $response->getStatus(), 'DELETE ohne Manage-Recht muss 403 liefern.');
    assertSameValue(true, isset($mapper->rows[CELL_KEY]), 'Deny darf die Notiz nicht löschen.');
}
