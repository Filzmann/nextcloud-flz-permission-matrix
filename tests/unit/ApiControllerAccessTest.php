<?php

declare(strict_types=1);

namespace OCP {
    interface IRequest {
        public function getParams(): array;
    }
}

namespace OCP\AppFramework {
    class Http {
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
        public const STATUS_NOT_FOUND = 404;
        public const STATUS_INTERNAL_SERVER_ERROR = 500;
    }

    class Controller {
        public function __construct(string $appName, protected \OCP\IRequest $request) {
        }
    }
}

namespace OCP\AppFramework\Http {
    class Response {
        public function __construct(protected int $status = 200) {
        }

        public function getStatus(): int {
            return $this->status;
        }
    }

    class DataResponse extends Response {
        public function __construct(private mixed $data = [], int $status = 200) {
            parent::__construct($status);
        }

        public function getData(): mixed {
            return $this->data;
        }
    }

    class DataDownloadResponse extends Response {
        public function __construct(string $content, string $filename, string $contentType) {
            parent::__construct();
        }
    }
}

namespace OCP\AppFramework\Http\Attribute {
    #[\Attribute(\Attribute::TARGET_METHOD)]
    class NoAdminRequired {
    }

    #[\Attribute(\Attribute::TARGET_METHOD)]
    class NoCSRFRequired {
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    class Application {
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
    use OCA\FlzPermissionMatrix\Controller\ApiController;
    use OCA\FlzPermissionMatrix\Db\ExportMapper;
    use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Model\Snapshot;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\BaselineService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\DiffService;
    use OCA\FlzPermissionMatrix\Service\ExportService;
    use OCA\FlzPermissionMatrix\Service\RowApprovalService;
    use OCA\FlzPermissionMatrix\Service\ScannerService;
    use OCA\FlzPermissionMatrix\Model\MatrixRow;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    class ApiAccessTestRequest implements IRequest {
        public function __construct(private array $params = []) {
        }

        public function getParams(): array {
            return $this->params;
        }
    }

    class ApiAccessTestAccess extends AccessService {
        public bool $viewAllowed = false;
        public bool $scanAllowed = false;
        public bool $manageAllowed = false;
        public bool $approveAllowed = false;

        public function __construct() {
        }

        public function assertCanView(): void {
            if (!$this->viewAllowed) {
                throw new AccessDeniedException('Zugriff verweigert.');
            }
        }

        public function assertCanManage(): void {
            if (!$this->manageAllowed) {
                throw new AccessDeniedException('Zugriff verweigert.');
            }
        }

        public function assertCanScan(): void {
            if (!$this->scanAllowed) {
                throw new AccessDeniedException('Zugriff verweigert.');
            }
        }

        public function canScanCurrentUser(): bool {
            return $this->scanAllowed;
        }

        public function canManageCurrentUser(): bool {
            return $this->manageAllowed;
        }

        public function canApproveCurrentUser(): bool {
            return $this->approveAllowed;
        }

        public function currentUserId(): ?string {
            return 'test-user';
        }
    }

    class ApiAccessTestSnapshots extends SnapshotMapper {
        public int $latestCalls = 0;

        public function __construct() {
        }

        public function latest(): ?Snapshot {
            $this->latestCalls++;
            return null;
        }

        public function find(string $snapshotId): ?Snapshot {
            return null;
        }
    }

    class ApiAccessTestScanner extends ScannerService {
        public int $scanCalls = 0;

        public function __construct() {
        }

        public function scan(?string $createdBy = null, bool $persist = true): Snapshot {
            $this->scanCalls++;
            return new Snapshot('scan-test', '2026-10-31T12:00:00+00:00', '34.0.0', [], [], []);
        }
    }

    class ApiAccessTestBaseline extends BaselineService {
        public int $setCalls = 0;

        public function __construct() {
        }

        public function currentBaselineId(): string {
            return '';
        }

        public function setBaseline(string $snapshotId): Snapshot {
            $this->setCalls++;
            return new Snapshot($snapshotId, '2026-10-31T12:00:00+00:00', '34.0.0', [], [], []);
        }
    }

    class ApiAccessTestExportMapper extends ExportMapper {
        public function __construct() {
        }
    }

    class ApiAccessTestConfig extends ConfigService {
        public function __construct() {
        }

        public function exportFormats(): array {
            return ['md', 'csv', 'json', 'html'];
        }
    }

    class ApiAccessTestAudit extends AuditLogService {
        public array $actions = [];

        public function __construct() {
        }

        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->actions[] = $action;
        }
    }

    class ApiAccessTestLogger implements LoggerInterface {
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

    $access = new ApiAccessTestAccess();
    $snapshots = new ApiAccessTestSnapshots();
    $scanner = new ApiAccessTestScanner();
    $audit = new ApiAccessTestAudit();
    $controller = new ApiController(
        new ApiAccessTestRequest(),
        $access,
        $snapshots,
        $scanner,
        new ApiAccessTestBaseline(),
        new DiffService(),
        new ExportService(new ApiAccessTestConfig()),
        new ApiAccessTestExportMapper(),
        $audit,
        new ApiAccessTestLogger()
    );

    $deniedState = $controller->state();
    assertSameValue(403, $deniedState->getStatus(), 'Direct state requests without viewer rights must be forbidden.');
    assertSameValue(0, $snapshots->latestCalls, 'Authorization must run before snapshot data is read.');
    assertSameValue(['api.state.denied'], $audit->actions, 'Denied state access must be audited.');

    $deniedScan = $controller->scan();
    assertSameValue(403, $deniedScan->getStatus(), 'Direct scan requests without scan rights must be forbidden.');
    assertSameValue(0, $scanner->scanCalls, 'Authorization must run before a scan changes state.');
    assertSameValue(['api.state.denied', 'api.scan.denied'], $audit->actions, 'Denied management access must be audited.');

    $access->viewAllowed = true;
    $allowedState = $controller->state();
    assertSameValue(200, $allowedState->getStatus(), 'Configured viewers may call the state API.');
    assertSameValue(1, $snapshots->latestCalls, 'Allowed state requests should read the latest snapshot.');
    assertSameValue(true, $allowedState->getData()['ok'], 'Allowed state requests should return the regular payload.');
    assertSameValue(['md', 'csv', 'json', 'html'], $allowedState->getData()['export_formats'], 'State responses should expose the enforced export policy to the UI.');
    assertSameValue('api.state', $audit->actions[2], 'Allowed state access must be audited separately.');

    $access->scanAllowed = true;
    $allowedScan = $controller->scan();
    assertSameValue(200, $allowedScan->getStatus(), 'A view-only BR member with the separate scan capability may start a manual scan.');
    assertSameValue(1, $scanner->scanCalls, 'The authorized scan capability must reach the scanner exactly once.');
    assertSameValue('api.scan', $audit->actions[3], 'An allowed manual scan must be audited.');

    $missingDiff = $controller->diff('missing-a', 'missing-b');
    assertSameValue(404, $missingDiff->getStatus(), 'Missing snapshots must not be reported as authorization failures.');
    assertSameValue('api.diff.not_found', $audit->actions[4], 'Missing snapshot access must have a distinct audit outcome.');
    assertSameValue(
        true,
        class_exists(\OCA\FlzPermissionMatrix\Controller\ConfigController::class),
        'ConfigController must remain compatible with the protected request property of the Nextcloud base controller.'
    );

    // DP-10 Verwaltungsvertrag V1: Scan und Baseline brauchen ein explizites Opt-in.
    $optInAccess = new ApiAccessTestAccess();
    $optInAccess->scanAllowed = true;
    $optInAccess->manageAllowed = true;
    $optInSnapshots = new ApiAccessTestSnapshots();
    $optInScanner = new ApiAccessTestScanner();
    $optInAudit = new ApiAccessTestAudit();
    $optInBaseline = new ApiAccessTestBaseline();
    $buildOptIn = static function (array $params) use ($optInAccess, $optInSnapshots, $optInScanner, $optInAudit, $optInBaseline): ApiController {
        return new ApiController(
            new ApiAccessTestRequest($params),
            $optInAccess,
            $optInSnapshots,
            $optInScanner,
            $optInBaseline,
            new DiffService(),
            new ExportService(new ApiAccessTestConfig()),
            new ApiAccessTestExportMapper(),
            $optInAudit,
            new ApiAccessTestLogger(),
            null,
            new AdminWriteService()
        );
    };

    $scanNoOptIn = $buildOptIn([])->scan();
    assertSameValue(400, $scanNoOptIn->getStatus(), 'Scan ohne explizites Opt-in muss mit HTTP 400 abgelehnt werden.');
    assertSameValue(0, $optInScanner->scanCalls, 'Abgelehnter Scan darf den Scanner nicht aufrufen.');
    assertSameValue(['api.scan.opt_in_missing'], $optInAudit->actions, 'Abgelehntes Scan-Opt-in muss auditiert werden.');

    $scanCoerced = $buildOptIn(['opt_in' => '1'])->scan();
    assertSameValue(400, $scanCoerced->getStatus(), 'Truthy-koeriertes Opt-in (\'1\') darf nicht akzeptiert werden.');
    assertSameValue(0, $optInScanner->scanCalls, 'Koeriertes Opt-in darf keinen Scan auslösen.');

    $scanAllowed = $buildOptIn(['opt_in' => 'true'])->scan();
    assertSameValue(200, $scanAllowed->getStatus(), 'Scan mit explizitem Opt-in muss erlaubt sein.');
    assertSameValue(1, $optInScanner->scanCalls, 'Erlaubter Scan muss den Scanner genau einmal aufrufen.');
    assertSameValue('api.scan', $optInAudit->actions[2], 'Erlaubter Scan muss auditiert werden.');

    $baselineNoOptIn = $buildOptIn([])->setBaseline('snap-1');
    assertSameValue(400, $baselineNoOptIn->getStatus(), 'Baseline ohne Opt-in muss mit HTTP 400 abgelehnt werden.');
    assertSameValue('api.baseline.set.opt_in_missing', $optInAudit->actions[3], 'Abgelehntes Baseline-Opt-in muss auditiert werden.');

    $baselineAllowed = $buildOptIn(['opt_in' => 'true'])->setBaseline('snap-1');
    assertSameValue(200, $baselineAllowed->getStatus(), 'Baseline mit explizitem Opt-in muss erlaubt sein.');
    assertSameValue(1, $optInBaseline->setCalls, 'Erlaubte Baseline muss genau einmal gesetzt werden.');
    $setCallsBefore = $optInBaseline->setCalls;
    $baselineCoerced = $buildOptIn(['opt_in' => '0'])->setBaseline('snap-1');
    assertSameValue(400, $baselineCoerced->getStatus(), 'Falsches Opt-in darf die Baseline nicht ändern.');
    assertSameValue($setCallsBefore, $optInBaseline->setCalls, 'Abgelehnte Baseline darf nicht persistieren.');

    // --- state() wendet BR-Freigaben auf den letzten Snapshot an (sonst spiegelt der
    // Switch eine soeben gesetzte Freigabe nicht wider, bis ein neuer Scan läuft) ---
    $row = new MatrixRow('App', 'activity', 'Aktivität', 'App-Nutzung', 'use', 'NOT_APPROVED', 'core-app-config', 'high', []);
    $snapshotWithRow = new Snapshot('snap-row', '2026-12-19T18:28:01+00:00', '35.0.4', ['Betriebsrat'], [], [$row]);
    $snapshotsWithRow = new class($snapshotWithRow) extends SnapshotMapper {
        public function __construct(private ?Snapshot $snap) {}
        public function latest(): ?Snapshot { return $this->snap; }
    };
    // MatrixRow::key() ist sha1 — der Row-Key im Config muss zum echten Key passen
    $approvalConfig = new class($row->key()) extends ConfigService {
        public function __construct(private string $key) {}
        public function approvedRowKeys(): array { return [$this->key]; }
        public function approvedRowTimes(): array { return [$this->key => '2026-12-29T08:00:00+00:00']; }
        public function exportFormats(): array { return ['md', 'csv', 'json', 'html']; }
    };
    $approvals = new RowApprovalService($approvalConfig, $snapshotsWithRow, new ApiAccessTestAudit());
    $accessApprove = new ApiAccessTestAccess();
    $accessApprove->viewAllowed = true;
    $accessApprove->approveAllowed = true;
    $stateController = new ApiController(
        new ApiAccessTestRequest(),
        $accessApprove,
        $snapshotsWithRow,
        new ApiAccessTestScanner(),
        new ApiAccessTestBaseline(),
        new DiffService(),
        new ExportService($approvalConfig),
        new ApiAccessTestExportMapper(),
        new ApiAccessTestAudit(),
        new ApiAccessTestLogger(),
        null,
        null,
        null,
        null,
        null,
        null,
        $approvals,
    );
    $stateResponse = $stateController->state();
    assertSameValue(200, $stateResponse->getStatus(), 'state() muss mit BR-Freigabe-Service 200 liefern.');
    $matrix = $stateResponse->getData()['snapshot']['matrix'] ?? [];
    assertSameValue('APPROVED', $matrix[0]['status'] ?? '', 'Freigegebene Zeile muss im state()-Snapshot APPROVED tragen (Switch spiegelt die Freigabe sofort).');
    assertSameValue([$row->key()], $stateResponse->getData()['approved_row_keys'], 'approved_row_keys muessen fuer BR-Mitglieder geliefert werden.');

    echo 'ApiController access tests passed' . PHP_EOL;
}
