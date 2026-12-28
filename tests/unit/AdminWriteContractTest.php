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
    use OCA\FlzPermissionMatrix\Controller\ConfigController;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Exception\OptInMissingException;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AdminWriteService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCP\IRequest;
    use Psr\Log\LoggerInterface;

    function assertOptInThrows(callable $callback, string $message): void {
        try {
            $callback();
        } catch (OptInMissingException) {
            return;
        }
        throw new RuntimeException($message . ' – keine OptInMissingException geworfen.');
    }

    final class AdminWriteTestRequest implements IRequest {
        public function __construct(private array $params) {}
        public function getParams(): array { return $this->params; }
    }

    final class AdminWriteTestAccess extends AccessService {
        public function __construct(public bool $allowed) {}
        public function assertCanManage(): void {
            if (!$this->allowed) throw new AccessDeniedException('Zugriff verweigert.');
        }
    }

    final class AdminWriteTestConfig extends ConfigService {
        public int $saveCalls = 0;
        public array $lastPayload = [];
        public function __construct(private array $current) {}
        public function toArray(): array { return $this->current; }
        public function save(array $payload): array {
            $this->saveCalls++;
            $this->lastPayload = $payload;
            return array_merge($this->current, $payload);
        }
    }

    final class AdminWriteTestAudit extends AuditLogService {
        /** @var list<array{0:string,1:array}> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = [$action, $details];
        }
    }

    final class AdminWriteTestLogger implements LoggerInterface {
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

    // Fachliche Invariante (DP-10, ADR 0003 Erweiterung 2026-11-27): Jede schreibende
    // Verwaltungsaktion der Matrix läuft über den versionierten Vertrag AdminWriteService
    // V1, braucht ein explizites Opt-in (bool true bzw. 'true' – keine truthy-Koercion) und
    // wird mit Domäne sowie Alt-/Neuwerten auditiert. Ohne Opt-in oder ohne DPO-Recht
    // ändert sich kein Zustand.
    // Ebene: Unit-/Controller-Test mit echtem AdminWriteService und gefakten
    // Access-/Config-/Audit-Services. Beweist: Opt-in-Vertrag, 400/403-Pfade, Audit-Details.
    // Beweist nicht: CSRF (Routen-Attribut), HTTP-Routing, echte DB.

    // Test 1: Vertragskonstanten – Domänen und Version sind stabil.
    assertSameValue(['config', 'baseline', 'scan', 'admin_grant', 'cell_note', 'right_change'], AdminWriteService::DOMAINS, 'Der Verwaltungsvertrag V1 muss genau die sechs Domänen führen (BPM-CELL-EDIT 2026-12-28: cell_note; BPM-RIGHT-CHANGE 2026-12-29: right_change additiv ergänzt).');
    assertSameValue('1.0', AdminWriteService::CONTRACT_VERSION, 'Der Verwaltungsvertrag muss versioniert sein.');

    // Test 2 (positiv): explizites Opt-in wird akzeptiert.
    $service = new AdminWriteService();
    $service->assertOptIn('config', true);
    $service->assertOptIn('baseline', 'true');
    $service->assertOptIn('scan', true);
    $service->assertOptIn('admin_grant', 'true');
    $service->assertOptIn('cell_note', true);
    $service->assertOptIn('right_change', 'true');

    // Test 3 (negativ/Manipulation): fehlendes, falsches oder truthy-koeriertes Opt-in wird abgelehnt.
    foreach ([null, false, '0', '1', 1, 'yes', ''] as $badValue) {
        assertOptInThrows(static fn() => $service->assertOptIn('config', $badValue), 'Opt-in ' . var_export($badValue, true) . ' darf nicht als explizites Opt-in gelten.');
    }
    assertOptInThrows(static fn() => $service->assertOptIn('matrix', true), 'Unbekannte Domänen dürfen nicht schreibbar sein.');

    // Test 4 (Allow): DPO mit explizitem Opt-in darf speichern; Audit enthält Domäne und Alt-/Neuwerte.
    $auditAllow = new AdminWriteTestAudit();
    $configAllow = new AdminWriteTestConfig(['retention' => 50, 'strict_mode' => false]);
    $controllerAllow = new ConfigController(
        new AdminWriteTestRequest(['retention' => '120', 'strict_mode' => '1', 'opt_in' => 'true']),
        new AdminWriteTestAccess(true),
        $configAllow,
        $auditAllow,
        new AdminWriteTestLogger(),
        null,
        new AdminWriteService(),
    );
    $responseAllow = $controllerAllow->save();
    assertSameValue(200, $responseAllow->getStatus(), 'Erlaubtes Opt-in muss die Konfiguration speichern.');
    assertSameValue(1, $configAllow->saveCalls, 'Der Config-Service muss genau einmal aufgerufen werden.');
    assertSameValue('120', $configAllow->lastPayload['retention'], 'Der Payload muss den fachlichen Wert enthalten.');
    assertSameValue('api.config.save', $auditAllow->records[0][0] ?? '', 'Erfolgreiche Schreibaktion muss auditiert werden.');
    $detailsAllow = $auditAllow->records[0][1] ?? [];
    assertSameValue('config', $detailsAllow['domain'] ?? null, 'Audit-Details müssen die Domäne führen.');
    $changesAllow = $detailsAllow['changes'] ?? [];
    assertSameValue(['old' => 50, 'new' => '120'], $changesAllow['retention'] ?? null, 'Audit-Details müssen Alt-/Neuwerte der Änderung führen.');
    assertSameValue(['old' => false, 'new' => '1'], $changesAllow['strict_mode'] ?? null, 'Jede geänderte Domäne muss mit Alt-/Neuwert auditiert werden.');

    // Test 5 (Deny/Manipulation): fehlendes oder koeriertes Opt-in → 400 ohne Zustandsänderung.
    foreach ([null, '1', false] as $badOptIn) {
        $audit = new AdminWriteTestAudit();
        $config = new AdminWriteTestConfig(['retention' => 50]);
        $params = ['retention' => '120'];
        if ($badOptIn !== null) $params['opt_in'] = $badOptIn;
        $controller = new ConfigController(
            new AdminWriteTestRequest($params),
            new AdminWriteTestAccess(true),
            $config,
            $audit,
            new AdminWriteTestLogger(),
            null,
            new AdminWriteService(),
        );
        $response = $controller->save();
        assertSameValue(400, $response->getStatus(), 'Opt-in ' . var_export($badOptIn, true) . ' muss mit HTTP 400 abgelehnt werden.');
        assertSameValue(0, $config->saveCalls, 'Abgelehntes Opt-in darf keine Persistenz auslösen.');
        assertSameValue('api.config.save.opt_in_missing', $audit->records[0][0] ?? '', 'Abgelehntes Opt-in muss als solches auditiert werden.');
    }

    // Test 6 (Deny): ohne Verwaltungsrecht → 403, auch mit Opt-in; kein Seiteneffekt.
    $auditDenied = new AdminWriteTestAudit();
    $configDenied = new AdminWriteTestConfig(['retention' => 50]);
    $controllerDenied = new ConfigController(
        new AdminWriteTestRequest(['retention' => '120', 'opt_in' => 'true']),
        new AdminWriteTestAccess(false),
        $configDenied,
        $auditDenied,
        new AdminWriteTestLogger(),
        null,
        new AdminWriteService(),
    );
    assertSameValue(403, $controllerDenied->save()->getStatus(), 'Nicht-DPO darf trotz Opt-in nicht schreiben.');
    assertSameValue(0, $configDenied->saveCalls, 'Verweigerter Schreibzugriff darf keine Persistenz auslösen.');
    assertSameValue(['api.config.save.denied'], array_column($auditDenied->records, 0), 'Verweigerter Zugriff muss auditiert werden.');
}
