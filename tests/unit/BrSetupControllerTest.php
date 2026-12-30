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
    use OCA\FlzPermissionMatrix\Controller\BrSetupController;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    final class BrSetupTestRequest implements IRequest {
        public function __construct(private array $params) {}
        public function getParams(): array { return $this->params; }
    }

    final class BrSetupTestAccess extends AccessService {
        public function __construct(public bool $allowed) {}
        public function assertCanManage(): void {
            if (!$this->allowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
    }

    final class BrSetupTestConfig extends ConfigService {
        public int $saveCalls = 0;
        public array $lastSaved = [];
        public ?\Throwable $failWith = null;
        public function __construct(private array $brGroups = ['member' => '', 'chair' => '', 'deputy' => '']) {}
        public function brGroups(): array { return $this->brGroups; }
        public function saveBrGroups(array $roles): array {
            $this->saveCalls++;
            $this->lastSaved = $roles;
            if ($this->failWith !== null) throw $this->failWith;
            $this->brGroups = ['member' => $roles['member'], 'chair' => $roles['chair'], 'deputy' => $roles['deputy']];
            return $this->brGroups;
        }
        public array $customRoles = [];
        public function customRoles(): array { return $this->customRoles; }
        public function saveCustomRoles(array $roles): array { $this->customRoles = $roles; return $roles; }
    }

    final class BrSetupTestOrganization extends OrganizationSnapshotService {
        public function __construct(private array $payload) {}
        public function snapshot(): array { return $this->payload; }
    }

    final class BrSetupTestGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class BrSetupTestGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function get(string $gid): ?IGroup { return in_array($gid, $this->gids, true) ? new BrSetupTestGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new BrSetupTestGroup($gid), $this->gids));
        }
    }

    final class BrSetupTestAudit extends AuditLogService {
        /** @var array<int,array{action:string,details:array}> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action, 'details' => $details];
        }
    }

    final class BrSetupTestLogger implements LoggerInterface {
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

    function brSetupOrgPayload(): array {
        return [
            'status' => 'VALID',
            'contract_version' => '1.0',
            'definition_version' => 5,
            'checksum' => 'checksum',
            'roles' => [],
            'areas' => [],
            'identity_groups' => [],
            'warning' => null,
        ];
    }

    function brSetupController(
        array $params,
        bool $allowed,
        BrSetupTestConfig $config,
        ?BrSetupTestAudit &$audit = null,
        ?BrSetupTestLogger &$logger = null,
    ): BrSetupController {
        $audit = new BrSetupTestAudit();
        $logger = new BrSetupTestLogger();
        $brGroups = new BrGroupConfigService(
            $config,
            new BrSetupTestOrganization(brSetupOrgPayload()),
            new BrSetupTestGroupManager(['BR-Mitglieder', 'Betriebsrat']),
        );

        return new BrSetupController(
            new BrSetupTestRequest($params),
            new BrSetupTestAccess($allowed),
            $brGroups,
            $audit,
            $logger,
            null,
            new AdminWriteService(),
        );
    }

    // Lesen nur mit Verwaltungsrecht; Audit wird geführt.
    $getAudit = null;
    $get = brSetupController([], true, new BrSetupTestConfig(), $getAudit);
    $getResponse = $get->get();
    assertSameValue(200, $getResponse->getStatus(), 'Authorized BR-setup reads should succeed.');
    assertSameValue(true, $getResponse->getData()['ok'], 'The read response must be ok.');
    assertSameValue(false, $getResponse->getData()['setup']['configured'], 'Without app config or organization mapping the setup is not configured.');
    assertSameValue(false, $getResponse->getData()['setup']['app_configured'], 'Without app-local pinning the first start is still open.');
    assertSameValue(['Betriebsrat', 'BR-Mitglieder'], $getResponse->getData()['setup']['groups'], 'All existing native groups should be offered sorted.');
    assertSameValue([['action' => 'api.br_setup.get', 'details' => []]], $getAudit->records, 'Reads must be audited.');

    // Lesen ohne Verwaltungsrecht wird serverseitig abgelehnt.
    $deniedGetAudit = null;
    $deniedGet = brSetupController([], false, new BrSetupTestConfig(), $deniedGetAudit);
    assertSameValue(403, $deniedGet->get()->getStatus(), 'Unauthorized BR-setup reads must be rejected server-side.');
    assertSameValue([['action' => 'api.br_setup.get.denied', 'details' => []]], $deniedGetAudit->records, 'Denied reads must be audited.');

    // Schreiben ohne Verwaltungsrecht erreicht die Persistenz nicht.
    $deniedConfig = new BrSetupTestConfig();
    $deniedSaveAudit = null;
    $deniedSave = brSetupController(['member' => 'BR-Mitglieder', 'opt_in' => 'true'], false, $deniedConfig, $deniedSaveAudit);
    assertSameValue(403, $deniedSave->save()->getStatus(), 'Unauthorized BR-setup writes must be rejected server-side.');
    assertSameValue(0, $deniedConfig->saveCalls, 'Denied writes must not reach persistence.');
    assertSameValue('api.br_setup.save.denied', $deniedSaveAudit->records[0]['action'], 'Denied writes must be audited.');

    // Schreiben ohne explizites Opt-in wird abgelehnt.
    $optInConfig = new BrSetupTestConfig();
    $optInAudit = null;
    $optIn = brSetupController(['member' => 'BR-Mitglieder'], true, $optInConfig, $optInAudit);
    assertSameValue(400, $optIn->save()->getStatus(), 'Writes without explicit opt-in must return HTTP 400.');
    assertSameValue(0, $optInConfig->saveCalls, 'Missing opt-in must not reach persistence.');
    assertSameValue('api.br_setup.save.opt_in_missing', $optInAudit->records[0]['action'], 'Missing opt-in must be distinguishable in the audit.');

    // Falsches Opt-in (truthy, aber nicht explizit) wird ebenso abgelehnt.
    $truthyConfig = new BrSetupTestConfig();
    $truthy = brSetupController(['member' => 'BR-Mitglieder', 'opt_in' => '1'], true, $truthyConfig, $truthyAudit);
    assertSameValue(400, $truthy->save()->getStatus(), 'Non-explicit truthy opt-in must be rejected.');
    assertSameValue(0, $truthyConfig->saveCalls, 'Non-explicit opt-in must not reach persistence.');

    // Unbekannte Gruppe wird mit 400 abgelehnt und nicht als interner Fehler geloggt.
    $unknownConfig = new BrSetupTestConfig();
    $unknownAudit = null;
    $unknownLogger = null;
    $unknown = brSetupController(['member' => 'Unbekannte-Gruppe', 'opt_in' => 'true'], true, $unknownConfig, $unknownAudit, $unknownLogger);
    $unknownResponse = $unknown->save();
    assertSameValue(400, $unknownResponse->getStatus(), 'Unknown groups must return HTTP 400.');
    assertContainsText('existiert nicht', $unknownResponse->getData()['message'], 'The rejection should name the unknown group problem.');
    assertSameValue(0, $unknownConfig->saveCalls, 'Rejected writes must not reach persistence.');
    assertSameValue('api.br_setup.save.rejected', $unknownAudit->records[0]['action'], 'Validation rejections must be distinguishable in the audit.');
    assertSameValue([], $unknownLogger->errors, 'Expected validation problems must not be logged as internal failures.');

    // Fehlende Pflichtangabe Mitgliedergruppe wird mit 400 abgelehnt.
    $emptyConfig = new BrSetupTestConfig();
    $emptyAudit = null;
    $empty = brSetupController(['member' => '', 'opt_in' => 'true'], true, $emptyConfig, $emptyAudit);
    $emptyResponse = $empty->save();
    assertSameValue(400, $emptyResponse->getStatus(), 'Missing member group must return HTTP 400.');
    assertContainsText('Pflichtangabe', $emptyResponse->getData()['message'], 'The rejection should name the required member group.');
    assertSameValue('api.br_setup.save.rejected', $emptyAudit->records[0]['action'], 'Missing member group must be audited as rejected.');

    // Erfolgreiches Speichern: nur Allowlist-Felder erreichen die Persistenz, Audit enthält die Änderung.
    $okConfig = new BrSetupTestConfig();
    $okAudit = null;
    $ok = brSetupController([
        'member' => 'BR-Mitglieder',
        'chair' => '',
        'deputy' => 'Betriebsrat',
        'opt_in' => 'true',
        'ignored' => 'must-not-pass',
    ], true, $okConfig, $okAudit);
    $okResponse = $ok->save();
    assertSameValue(200, $okResponse->getStatus(), 'Authorized valid BR-setup writes should succeed.');
    assertSameValue(true, $okResponse->getData()['ok'], 'The save response must be ok.');
    assertSameValue(true, $okResponse->getData()['setup']['configured'], 'After saving the member group the setup is configured.');
    assertSameValue(true, $okResponse->getData()['setup']['app_configured'], 'After saving the member group the first start is pinned app-locally.');
    assertSameValue(1, $okConfig->saveCalls, 'The authorized path should persist exactly once.');
    assertSameValue(
        ['member' => 'BR-Mitglieder', 'chair' => '', 'deputy' => 'Betriebsrat'],
        $okConfig->lastSaved,
        'Only allowlisted role fields should reach persistence.'
    );
    assertSameValue('api.br_setup.save', $okAudit->records[0]['action'], 'Successful writes must be audited.');
    assertSameValue('config', $okAudit->records[0]['details']['domain'] ?? '', 'The audit details must name the config domain.');
    assertSameValue(
        ['group_id' => 'BR-Mitglieder', 'source' => 'app-config'],
        array_intersect_key($okAudit->records[0]['details']['changes']['member']['new'] ?? [], ['group_id' => '', 'source' => '']),
        'The audit change must record the new member role.'
    );

    // Unerwarteter Fehler wird als 500 gemeldet, audiert und geloggt.
    $failConfig = new BrSetupTestConfig();
    $failConfig->failWith = new \RuntimeException('kaputt');
    $failAudit = null;
    $failLogger = null;
    $fail = brSetupController(['member' => 'BR-Mitglieder', 'opt_in' => 'true'], true, $failConfig, $failAudit, $failLogger);
    assertSameValue(500, $fail->save()->getStatus(), 'Unexpected failures must return HTTP 500.');
    assertSameValue('api.br_setup.save.failed', $failAudit->records[0]['action'], 'Unexpected failures must be audited as failed.');
    assertSameValue(1, count($failLogger->errors), 'Unexpected failures must be logged.');

    echo 'BrSetupController tests passed' . PHP_EOL;
}
