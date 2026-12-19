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
    use OCA\FlzPermissionMatrix\Service\ScannerService;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    // Fachliche Invariante (DP-10, ADR 0003 Erweiterung 2026-11-27, Lifecycle):
    // Der schreibende Verwaltungsvertrag V1 fuehrt jeden Berechtigungseintrag der
    // verwaltbaren Domaenen durch den vollen Lebenszyklus Anlegen -> Aendern ->
    // Entfernen. Ohne explizites Opt-in (bool true bzw. 'true') oder ohne
    // Verwaltungsrecht (AccessService::assertCanManage) aendert sich kein Zustand;
    // jede ausgefuehrte Aenderung schreibt einen Audit-Eintrag mit Domaene und
    // Alt-/Neuwerten. Ebene: Unit-/Controller-Test mit echtem BaselineService und
    // AdminWriteService, gefakten Access-/Snapshot-/Audit-Services.
    // Beweist: Lifecycle der Baseline-Domaene (setzen/aendern/entfernen), 200/400/403/404,
    // Audit-Details mit Alt-/Neuwerten, keine Seiteneffekte bei Deny/Manipulation.
    // Beweist nicht: CSRF (Routen-Attribut, siehe AdminWriteContractRoutesTest), echte DB.

    final class LifecycleTestRequest implements IRequest {
        public function __construct(private array $params) {}
        public function getParams(): array { return $this->params; }
    }

    final class LifecycleTestAccess extends AccessService {
        public function __construct(public bool $manageAllowed) {}
        public function assertCanManage(): void {
            if (!$this->manageAllowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
        public function assertCanView(): void {
            if (!$this->manageAllowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
        public function assertCanScan(): void {
            if (!$this->manageAllowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
        public function canManageCurrentUser(): bool { return $this->manageAllowed; }
        public function canScanCurrentUser(): bool { return $this->manageAllowed; }
        public function currentUserId(): ?string { return 'lifecycle-tester'; }
    }

    final class LifecycleTestConfig extends ConfigService {
        public function __construct(public string $baseline = '') {}
        public function baselineSnapshot(): string { return $this->baseline; }
        public function setBaselineSnapshot(string $snapshotId): void { $this->baseline = $snapshotId; }
        public function exportFormats(): array { return ['md', 'csv', 'json', 'html']; }
    }

    final class LifecycleTestSnapshots extends SnapshotMapper {
        /** @var array<string,Snapshot> */
        public array $store = [];
        public function __construct() {}
        public function latest(): ?Snapshot { return null; }
        public function find(string $snapshotId): ?Snapshot { return $this->store[$snapshotId] ?? null; }
        public function list(int $limit = 50): array { return array_values($this->store); }
    }

    final class LifecycleTestScanner extends ScannerService {
        public function __construct() {}
        public function scan(?string $createdBy = null, bool $persist = true): Snapshot {
            return new Snapshot('scan-lifecycle', '2026-12-19T12:00:00+00:00', '34.0.0', [], [], []);
        }
    }

    final class LifecycleTestExportMapper extends ExportMapper {
        public function __construct() {}
    }

    final class LifecycleTestAudit extends AuditLogService {
        /** @var list<array{action:string,snapshot:?string,details:array}> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action, 'snapshot' => $snapshotId, 'details' => $details];
        }
    }

    final class LifecycleTestLogger implements LoggerInterface {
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

    function lifecycleController(
        LifecycleTestRequest $request,
        LifecycleTestAccess $access,
        BaselineService $baseline,
        LifecycleTestSnapshots $snapshots,
        LifecycleTestAudit $audit,
    ): ApiController {
        return new ApiController(
            $request,
            $access,
            $snapshots,
            new LifecycleTestScanner(),
            $baseline,
            new DiffService(),
            new ExportService(new LifecycleTestConfig()),
            new LifecycleTestExportMapper(),
            $audit,
            new LifecycleTestLogger(),
            null,
            new AdminWriteService(),
        );
    }

    function makeSnapshot(string $id): Snapshot {
        return new Snapshot($id, '2026-12-19T12:00:00+00:00', '34.0.0', [], [], []);
    }

    // --- Service-Lifecycle: Anlegen -> Aendern -> Entfernen (idempotent) ---
    $config = new LifecycleTestConfig();
    $snapshots = new LifecycleTestSnapshots();
    $snapshots->store['snap-1'] = makeSnapshot('snap-1');
    $snapshots->store['snap-2'] = makeSnapshot('snap-2');
    $service = new BaselineService($config, $snapshots);

    $service->setBaseline('snap-1');
    assertSameValue('snap-1', $service->currentBaselineId(), 'Anlegen: Baseline muss nach dem Setzen sichtbar sein.');
    $service->setBaseline('snap-2');
    assertSameValue('snap-2', $service->currentBaselineId(), 'Aendern: Erneutes Setzen muss die Baseline ersetzen.');
    assertSameValue('snap-2', $service->clearBaseline(), 'Entfernen: clearBaseline muss die entfernte Baseline-ID liefern.');
    assertSameValue('', $service->currentBaselineId(), 'Entfernen: Nach clearBaseline muss die Baseline leer sein.');
    assertSameValue(null, $service->clearBaseline(), 'Entfernen: Erneutes clearBaseline ist idempotent und liefert null.');

    // --- Allow: verwaltende*r Akteur*in mit explizitem Opt-in entfernt die Baseline ---
    $config = new LifecycleTestConfig('snap-1');
    $snapshots = new LifecycleTestSnapshots();
    $snapshots->store['snap-1'] = makeSnapshot('snap-1');
    $baseline = new BaselineService($config, $snapshots);
    $audit = new LifecycleTestAudit();
    $controller = lifecycleController(
        new LifecycleTestRequest(['opt_in' => 'true']),
        new LifecycleTestAccess(true),
        $baseline,
        $snapshots,
        $audit,
    );
    $response = $controller->clearBaseline();
    assertSameValue(200, $response->getStatus(), 'Allow: Opt-in + Verwaltungsrecht muss die Baseline entfernen (HTTP 200).');
    assertSameValue(true, $response->getData()['ok'] ?? null, 'Allow: Antwort muss ok=true liefern.');
    assertSameValue('snap-1', $response->getData()['removed'] ?? null, 'Allow: Antwort muss die entfernte Baseline-ID nennen.');
    assertSameValue('', $config->baseline, 'Allow: Baseline muss persistenzseitig entfernt sein.');
    $last = $audit->records[count($audit->records) - 1] ?? null;
    assertSameValue('api.baseline.clear', $last['action'] ?? null, 'Allow: Entfernen muss als api.baseline.clear auditiert werden.');
    assertSameValue('baseline', $last['details']['domain'] ?? null, 'Allow: Audit-Details muessen die Domaene baseline fuehren.');
    assertSameValue(
        ['old' => 'snap-1', 'new' => ''],
        $last['details']['changes']['baseline_snapshot'] ?? null,
        'Allow: Audit-Details muessen Alt-/Neuwert der Baseline fuehren.'
    );

    // --- Deny: ohne Verwaltungsrecht -> 403, keine Mutation, Audit ---
    $config = new LifecycleTestConfig('snap-1');
    $snapshots = new LifecycleTestSnapshots();
    $snapshots->store['snap-1'] = makeSnapshot('snap-1');
    $baseline = new BaselineService($config, $snapshots);
    $audit = new LifecycleTestAudit();
    $controller = lifecycleController(
        new LifecycleTestRequest(['opt_in' => 'true']),
        new LifecycleTestAccess(false),
        $baseline,
        $snapshots,
        $audit,
    );
    $response = $controller->clearBaseline();
    assertSameValue(403, $response->getStatus(), 'Deny: Ohne Verwaltungsrecht muss clearBaseline mit HTTP 403 abgelehnt werden.');
    assertSameValue('snap-1', $config->baseline, 'Deny: Verweigerter Zugriff darf die Baseline nicht aendern.');
    assertSameValue('api.baseline.clear.denied', $audit->records[0]['action'] ?? null, 'Deny: Verweigerter Zugriff muss auditiert werden.');

    // --- Manipulation: fehlendes/koeriertes Opt-in -> 400, keine Mutation, Audit ---
    foreach ([null, '1', 1, false, 'yes'] as $badOptIn) {
        $config = new LifecycleTestConfig('snap-1');
        $snapshots = new LifecycleTestSnapshots();
        $snapshots->store['snap-1'] = makeSnapshot('snap-1');
        $baseline = new BaselineService($config, $snapshots);
        $audit = new LifecycleTestAudit();
        $params = [];
        if ($badOptIn !== null) $params['opt_in'] = $badOptIn;
        $controller = lifecycleController(
            new LifecycleTestRequest($params),
            new LifecycleTestAccess(true),
            $baseline,
            $snapshots,
            $audit,
        );
        $response = $controller->clearBaseline();
        assertSameValue(400, $response->getStatus(), 'Manipulation: Opt-in ' . var_export($badOptIn, true) . ' muss mit HTTP 400 abgelehnt werden.');
        assertSameValue('snap-1', $config->baseline, 'Manipulation: Abgelehntes Opt-in darf die Baseline nicht aendern.');
        assertSameValue('api.baseline.clear.opt_in_missing', $audit->records[0]['action'] ?? null, 'Manipulation: Abgelehntes Opt-in muss als solches auditiert werden.');
    }

    // --- Manipulation: fremde Snapshot-ID -> 404, keine Mutation ---
    $config = new LifecycleTestConfig();
    $snapshots = new LifecycleTestSnapshots();
    $baseline = new BaselineService($config, $snapshots);
    $audit = new LifecycleTestAudit();
    $controller = lifecycleController(
        new LifecycleTestRequest(['opt_in' => 'true']),
        new LifecycleTestAccess(true),
        $baseline,
        $snapshots,
        $audit,
    );
    $response = $controller->setBaseline('foreign-snapshot');
    assertSameValue(404, $response->getStatus(), 'Manipulation: Unbekannte Snapshot-ID muss mit HTTP 404 abgelehnt werden.');
    assertSameValue('', $config->baseline, 'Manipulation: Fremdobjekt darf keine Baseline-Aenderung erzeugen.');
    assertSameValue('api.baseline.set.not_found', $audit->records[0]['action'] ?? null, 'Manipulation: Fremdobjekt muss auditiert werden.');

    // --- Lifecycle komplett ueber den Vertrag: Anlegen -> Aendern -> Entfernen ---
    $config = new LifecycleTestConfig();
    $snapshots = new LifecycleTestSnapshots();
    $snapshots->store['snap-1'] = makeSnapshot('snap-1');
    $snapshots->store['snap-2'] = makeSnapshot('snap-2');
    $baseline = new BaselineService($config, $snapshots);
    $audit = new LifecycleTestAudit();
    $access = new LifecycleTestAccess(true);

    $set1 = lifecycleController(new LifecycleTestRequest(['opt_in' => 'true']), $access, $baseline, $snapshots, $audit)->setBaseline('snap-1');
    assertSameValue(200, $set1->getStatus(), 'Lifecycle Anlegen: Setzen der Baseline muss erlaubt sein.');
    $set2 = lifecycleController(new LifecycleTestRequest(['opt_in' => true]), $access, $baseline, $snapshots, $audit)->setBaseline('snap-2');
    assertSameValue(200, $set2->getStatus(), 'Lifecycle Aendern: Ersetzen der Baseline muss erlaubt sein.');
    $clear = lifecycleController(new LifecycleTestRequest(['opt_in' => 'true']), $access, $baseline, $snapshots, $audit)->clearBaseline();
    assertSameValue(200, $clear->getStatus(), 'Lifecycle Entfernen: clearBaseline muss erlaubt sein.');
    assertSameValue('', $baseline->currentBaselineId(), 'Lifecycle: Nach Anlegen/Aendern/Entfernen muss die Baseline leer sein.');
    assertSameValue(
        ['api.baseline.set', 'api.baseline.set', 'api.baseline.clear'],
        array_column($audit->records, 'action'),
        'Lifecycle: Jede Phase muss einzeln auditiert werden.'
    );
    assertSameValue(
        ['old' => 'snap-2', 'new' => ''],
        $audit->records[2]['details']['changes']['baseline_snapshot'] ?? null,
        'Lifecycle: Entfernen muss Alt-/Neuwert (snap-2 -> leer) auditieren.'
    );

    echo 'Admin write lifecycle tests passed' . PHP_EOL;
}
