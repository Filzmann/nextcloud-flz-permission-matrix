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
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array;
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool;
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int;
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void;
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void;
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void;
    }

    interface IGroup {
        public function getGID(): string;
    }

    interface IGroupManager {
        public function get(string $gid): ?IGroup;
        public function search(string $search, ?int $limit = null, ?int $offset = null): array;
        public function groupExists(string $gid): bool;
        public function createGroup(string $gid): ?IGroup;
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
    use OCA\FlzPermissionMatrix\Controller\DpoSetupController;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\DpoSetupService;
    use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Service\GroupProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    final class DpoCtlRequest implements IRequest {
        public function __construct(private array $params) {}
        public function getParams(): array { return $this->params; }
    }

    final class DpoCtlAccess extends AccessService {
        public function __construct(public bool $allowed) {}
        public function assertCanManage(): void {
            if (!$this->allowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
    }

    final class DpoCtlAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string { return (string)($this->values[$key] ?? $default); }
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return (bool)($this->values[$key] ?? $default); }
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int { return (int)($this->values[$key] ?? $default); }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void { $this->values[$key] = $value; }
    }

    final class DpoCtlGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class DpoCtlGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function get(string $gid): ?IGroup { return $this->groupExists($gid) ? new DpoCtlGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new DpoCtlGroup($gid), $this->gids));
        }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
        public function createGroup(string $gid): ?IGroup {
            if ($this->groupExists($gid)) return null;
            $this->gids[] = $gid;
            return new DpoCtlGroup($gid);
        }
    }

    final class DpoCtlAudit extends AuditLogService {
        /** @var array<int,array{action:string,details:array}> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action, 'details' => $details];
        }
    }

    final class DpoCtlLogger implements LoggerInterface {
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

    function dpoCtlController(
        array $params,
        bool $allowed,
        DpoCtlAppConfig $appConfig,
        DpoCtlGroupManager $groups,
        ?DpoCtlAudit &$audit = null,
    ): DpoSetupController {
        $audit = new DpoCtlAudit();
        $service = new DpoSetupService(
            new ConfigService($appConfig),
            $groups,
            new GroupProvisioningService($groups),
        );

        return new DpoSetupController(
            new DpoCtlRequest($params),
            new DpoCtlAccess($allowed),
            $service,
            $audit,
            new DpoCtlLogger(),
            null,
            new AdminWriteService(),
        );
    }

    // 1) GET ohne Manage-Recht -> 403, Audit denied
    $appConfig = new DpoCtlAppConfig();
    $groups = new DpoCtlGroupManager(['IT']);
    $controller = dpoCtlController([], false, $appConfig, $groups, $audit);
    $response = $controller->get();
    assertSameValue(403, $response->getStatus(), 'GET ohne Manage-Recht muss 403 liefern.');
    assertSameValue('api.dpo_setup.get.denied', $audit->records[0]['action'], 'Deny muss als api.dpo_setup.get.denied auditiert werden.');

    // 2) GET mit Manage-Recht -> 200 mit Setup-State
    $appConfig = new DpoCtlAppConfig();
    $groups = new DpoCtlGroupManager(['IT']);
    $controller = dpoCtlController([], true, $appConfig, $groups, $audit);
    $response = $controller->get();
    assertSameValue(200, $response->getStatus(), 'GET mit Manage-Recht muss 200 liefern.');
    $data = $response->getData();
    assertSameValue(true, $data['ok'], 'GET muss ok=true liefern.');
    assertSameValue('Datenschutzbeauftragte', $data['setup']['canonical_group'], 'GET liefert die kanonische DPO-Gruppe.');
    assertSameValue(false, $data['setup']['first_start_done'], 'GET zeigt offenen Erststart.');

    // 3) POST ohne Opt-in -> 400, kein State-Change
    $appConfig = new DpoCtlAppConfig();
    $groups = new DpoCtlGroupManager(['IT']);
    $controller = dpoCtlController(['mode' => 'spawn'], true, $appConfig, $groups, $audit);
    $response = $controller->save();
    assertSameValue(400, $response->getStatus(), 'POST ohne opt_in muss 400 liefern.');
    assertSameValue('api.dpo_setup.save.opt_in_missing', $audit->records[0]['action'], 'Fehlendes Opt-in muss auditiert werden.');
    assertSameValue(false, $groups->groupExists('Datenschutzbeauftragte'), 'Ohne Opt-in darf nichts gespawnt werden.');
    assertSameValue(false, (bool)($appConfig->values['first_start_done'] ?? false), 'Ohne Opt-in darf first_start_done nicht gesetzt werden.');

    // 4) POST mit opt_in und mode=spawn -> 200, Gruppe gespawnt + gepinnt, Audit mit Alt/Neu
    $appConfig = new DpoCtlAppConfig();
    $groups = new DpoCtlGroupManager(['IT']);
    $controller = dpoCtlController(['mode' => 'spawn', 'opt_in' => 'true'], true, $appConfig, $groups, $audit);
    $response = $controller->save();
    assertSameValue(200, $response->getStatus(), 'POST spawn mit opt_in muss 200 liefern.');
    $data = $response->getData();
    assertSameValue('Datenschutzbeauftragte', $data['setup']['pinned_group'], 'Spawn pinnt die kanonische Gruppe.');
    assertSameValue(true, $data['setup']['first_start_done'], 'Spawn schließt den Erststart ab.');
    assertSameValue(true, $groups->groupExists('Datenschutzbeauftragte'), 'Spawn legt die kanonische Gruppe an.');
    $saveRecords = array_values(array_filter($audit->records, static fn(array $r): bool => $r['action'] === 'api.dpo_setup.save'));
    assertSameValue(1, count($saveRecords), 'Erfolgreicher Save muss genau einmal als api.dpo_setup.save auditiert werden.');

    // 5) POST select mit fehlender Gruppe -> 400 rejected, kein State-Change
    $appConfig = new DpoCtlAppConfig();
    $groups = new DpoCtlGroupManager(['IT']);
    $controller = dpoCtlController(['mode' => 'select', 'group_id' => 'Ghost', 'opt_in' => 'true'], true, $appConfig, $groups, $audit);
    $response = $controller->save();
    assertSameValue(400, $response->getStatus(), 'Select einer fehlenden Gruppe muss 400 liefern.');
    assertSameValue('api.dpo_setup.save.rejected', $audit->records[0]['action'], 'Rejected muss auditiert werden.');
    assertSameValue('', $appConfig->values['dpo_group'] ?? '', 'Nach rejected darf nichts gepinnt sein.');

    // 6) POST ohne Manage-Recht -> 403, kein State-Change
    $appConfig = new DpoCtlAppConfig();
    $groups = new DpoCtlGroupManager(['IT']);
    $controller = dpoCtlController(['mode' => 'spawn', 'opt_in' => 'true'], false, $appConfig, $groups, $audit);
    $response = $controller->save();
    assertSameValue(403, $response->getStatus(), 'POST ohne Manage-Recht muss 403 liefern.');
    assertSameValue(false, $groups->groupExists('Datenschutzbeauftragte'), 'Deny darf nichts spawnen.');
    assertSameValue(false, (bool)($appConfig->values['first_start_done'] ?? false), 'Deny darf first_start_done nicht setzen.');
}
