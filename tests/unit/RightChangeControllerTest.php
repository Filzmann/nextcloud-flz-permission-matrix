<?php

declare(strict_types=1);

namespace OCP {
    interface IRequest {
        public function getParams(): array;
    }

    interface IL10N {
        public function t(string $text, array $parameters = []): string;
    }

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
    use OCA\FlzPermissionMatrix\Controller\RightChangeController;
    use OCA\FlzPermissionMatrix\Db\RightChangeMapper;
    use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Model\MatrixRow;
    use OCA\FlzPermissionMatrix\Model\Snapshot;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;
    use OCA\FlzPermissionMatrix\Service\AppGroupWriter;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\RightChangeService;
    use OCA\FlzPermissionMatrix\Service\RightWriterRegistry;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    final class RccRequest implements IRequest {
        public function __construct(private array $params) {}
        public function getParams(): array { return $this->params; }
    }

    final class RccAccess extends AccessService {
        public function __construct(public bool $canView, public bool $canManage) {}
        public function assertCanView(): void {
            if (!$this->canView) throw new AccessDeniedException('Zugriff verweigert.');
        }
        public function assertCanManage(): void {
            if (!$this->canManage) throw new AccessDeniedException('Zugriff verweigert.');
        }
        public function currentUserId(): string { return 'dpo-1'; }
    }

    final class RccAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string {
            return (string)($this->values[$appId . '/' . $key] ?? $default);
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void {
            $this->values[$appId . '/' . $key] = $value;
        }
    }

    final class RccGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class RccGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new RccGroup($gid), $this->gids));
        }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
    }

    final class RccChangeMapper extends RightChangeMapper {
        /** @var list<array> */
        public array $records = [];
        public function __construct() {}
        public function insert(array $change): void { $this->records[] = $change; }
        public function listBetween(?string $from, ?string $to): array { return $this->records; }
    }

    final class RccSnapshotMapper extends SnapshotMapper {
        public function __construct(private ?Snapshot $snapshot) {}
        public function latest(): ?Snapshot { return $this->snapshot; }
    }

    final class RccAudit extends AuditLogService {
        /** @var array<int,array{action:string}> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action];
        }
    }

    final class RccLogger implements LoggerInterface {
        public function emergency($message, array $context = []): void {}
        public function alert($message, array $context = []): void {}
        public function critical($message, array $context = []): void {}
        public function error($message, array $context = []): void {}
        public function warning($message, array $context = []): void {}
        public function notice($message, array $context = []): void {}
        public function info($message, array $context = []): void {}
        public function debug($message, array $context = []): void {}
        public function log($level, $message, array $context = []): void {}
    }

    final class RccDb implements \OCP\IDBConnection {
        public function beginTransaction(): void {}
        public function commit(): void {}
        public function rollBack(): void {}
    }

    function rccController(array $params, bool $canView, bool $canManage, RccChangeMapper $changes, ?RccAudit &$audit = null): RightChangeController {
        $audit = new RccAudit();
        $appRow = new MatrixRow('App', 'myapp', 'Meine App', '', 'use', 'NEW', 'adapter', 'high', []);
        $shareRow = new MatrixRow('Sharing', 'files_sharing', 'Freigabe', '', 'share', 'NEW', 'adapter', 'high', []);
        $snapshot = new Snapshot('snap-1', '2026-12-29 10:00:00', '34.0.6', ['IT', 'BR'], [], [$appRow, $shareRow]);
        $appConfig = new RccAppConfig();
        $appConfig->values['myapp/enabled'] = '["BR"]';
        $service = new RightChangeService(
            new RccSnapshotMapper($snapshot),
            new RightWriterRegistry([new AppGroupWriter($appConfig, new RccGroupManager(['IT', 'BR']))]),
            $changes,
            new RccDb(),
        );

        return new RightChangeController(
            new RccRequest($params),
            new RccAccess($canView, $canManage),
            $service,
            $audit,
            new RccLogger(),
            null,
            new AdminWriteService(),
        );
    }

    $appRow = new MatrixRow('App', 'myapp', 'Meine App', '', 'use', 'NEW', 'adapter', 'high', []);
    $shareRow = new MatrixRow('Sharing', 'files_sharing', 'Freigabe', '', 'share', 'NEW', 'adapter', 'high', []);
    $appKey = $appRow->key();
    $shareKey = $shareRow->key();

    // 1) GET list ohne View-Recht -> 403
    $changes = new RccChangeMapper();
    $controller = rccController([], false, false, $changes, $audit);
    $response = $controller->list();
    assertSameValue(403, $response->getStatus(), 'GET ohne View-Recht muss 403 liefern.');
    assertSameValue('api.right_changes.list.denied', $audit->records[0]['action'], 'Deny muss auditiert werden.');

    // 2) GET list mit View-Recht -> 200 (BR-Prüfung), auch ohne Manage
    $changes = new RccChangeMapper();
    $controller = rccController(['from' => '2026-12-01', 'to' => '2026-12-31'], true, false, $changes, $audit);
    $response = $controller->list();
    assertSameValue(200, $response->getStatus(), 'GET mit View-Recht muss 200 liefern.');
    assertSameValue(true, $response->getData()['ok'], 'GET muss ok=true liefern.');

    // 3) POST ohne Manage-Recht -> 403, nichts persistiert
    $changes = new RccChangeMapper();
    $controller = rccController(['row_key' => $appKey, 'group' => 'IT', 'action' => 'grant', 'opt_in' => 'true'], true, false, $changes, $audit);
    $response = $controller->apply();
    assertSameValue(403, $response->getStatus(), 'POST ohne Manage-Recht muss 403 liefern.');
    assertSameValue([], $changes->records, 'Deny darf nichts persistieren.');

    // 4) POST ohne Opt-in -> 400, nichts persistiert
    $changes = new RccChangeMapper();
    $controller = rccController(['row_key' => $appKey, 'group' => 'IT', 'action' => 'grant'], true, true, $changes, $audit);
    $response = $controller->apply();
    assertSameValue(400, $response->getStatus(), 'POST ohne opt_in muss 400 liefern.');
    assertSameValue('api.right_change.apply.opt_in_missing', $audit->records[0]['action'], 'Fehlendes Opt-in muss auditiert werden.');
    assertSameValue([], $changes->records, 'Ohne Opt-in darf nichts persistieren.');

    // 5) POST grant mit Opt-in -> 200, Änderung persistiert + auditiert
    $changes = new RccChangeMapper();
    $controller = rccController(['row_key' => $appKey, 'group' => 'IT', 'action' => 'grant', 'opt_in' => 'true'], true, true, $changes, $audit);
    $response = $controller->apply();
    assertSameValue(200, $response->getStatus(), 'POST grant mit opt_in muss 200 liefern.');
    assertSameValue('grant', $response->getData()['change']['action'], 'Aktion muss in der Antwort stehen.');
    assertSameValue(1, count($changes->records), 'Grant muss persistiert werden.');
    $applyRecords = array_values(array_filter($audit->records, static fn(array $r): bool => $r['action'] === 'api.right_change.apply'));
    assertSameValue(1, count($applyRecords), 'Erfolgreicher Apply muss auditiert werden.');

    // 6) POST auf Zeile ohne Writer -> 400 not_supported, nichts persistiert
    $changes = new RccChangeMapper();
    $controller = rccController(['row_key' => $shareKey, 'group' => 'IT', 'action' => 'grant', 'opt_in' => 'true'], true, true, $changes, $audit);
    $response = $controller->apply();
    assertSameValue(400, $response->getStatus(), 'Zeile ohne Writer muss 400 liefern.');
    assertSameValue('api.right_change.apply.not_supported', $audit->records[0]['action'], 'Not-supported muss auditiert werden.');
    assertSameValue([], $changes->records, 'Not-supported darf nichts persistieren.');

    // 7) POST mit ungültiger Aktion -> 400 rejected
    $changes = new RccChangeMapper();
    $controller = rccController(['row_key' => $appKey, 'group' => 'IT', 'action' => 'delete', 'opt_in' => 'true'], true, true, $changes, $audit);
    $response = $controller->apply();
    assertSameValue(400, $response->getStatus(), 'Ungültige Aktion muss 400 liefern.');
    assertSameValue([], $changes->records, 'Rejected darf nichts persistieren.');
}
