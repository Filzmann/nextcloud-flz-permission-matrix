<?php

declare(strict_types=1);

namespace OCP { interface IRequest {} }
namespace OC {
    class CapabilitiesManager { public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; } }
}
namespace OCP {
    final class Server {
        public static ?\OC\CapabilitiesManager $capabilitiesManager = null;
        public static function get(string $class): mixed {
            if ($class === '\\OC\\CapabilitiesManager') {
                if (self::$capabilitiesManager === null) throw new \RuntimeException('capabilities manager unavailable');
                return self::$capabilitiesManager;
            }
            throw new \RuntimeException('unknown service: ' . $class);
        }
    }
}
namespace OCP\AppFramework {
    class Controller { public function __construct(string $appId, \OCP\IRequest $request) {} }
    final class Http { public const STATUS_FORBIDDEN = 403; }
}
namespace OCP\AppFramework\Http {
    final class TemplateResponse {
        private int $status = 200;
        public function __construct(private string $appId, private string $template, private array $params = []) {}
        public function setStatus(int $status): void { $this->status = $status; }
        public function status(): int { return $this->status; }
        public function template(): string { return $this->template; }
        public function params(): array { return $this->params; }
    }
}
namespace OCP\AppFramework\Http\Attribute {
    #[\Attribute(\Attribute::TARGET_METHOD)] final class NoAdminRequired {}
    #[\Attribute(\Attribute::TARGET_METHOD)] final class NoCSRFRequired {}
}
namespace OCA\FlzPermissionMatrix\AppInfo { final class Application { public const APP_ID = 'flz_permission_matrix'; } }
namespace OCA\FlzPermissionMatrix\Service {
    class AccessService {
        public function __construct(public bool $view = false, public bool $manage = false, public bool $scan = false, public bool $approve = false) {}
        public function canViewCurrentUser(): bool { return $this->view; }
        public function canManageCurrentUser(): bool { return $this->manage; }
        public function canScanCurrentUser(): bool { return $this->scan; }
        public function canApproveCurrentUser(): bool { return $this->approve; }
    }
    class AuditLogService {
        public array $actions = [];
        public function record(string $action): void { $this->actions[] = $action; }
    }
    class TemporaryAdminAccessService implements \OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager {
        public function __construct(public bool $manage = false, public bool $missing = false) {}
        public function canManageGrants(): bool { return $this->manage; }
        public function currentAdminNeedsGrant(): bool { return $this->missing; }
        public function state(): array { return ['maxDurationMinutes' => 1440, 'history' => []]; }
        public function activate(string $targetUid, int $durationMinutes): array { return []; }
        public function revoke(string $targetUid): bool { return true; }
    }
    class ConfigService {
        public int $reads = 0;
        public function toArray(): array { $this->reads++; return ['scan_interval' => 'daily']; }
    }
}
namespace {
    use OCA\FlzPermissionMatrix\Controller\PageController;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\TemporaryAdminAccessService;

    // Factory statt geteilter Variable: Der CI-Coverage-Runner lädt Testdateien in
    // Closure-Scope, daher wären top-level-Variablen/`global` dort null.
    function pageRequest(): OCP\IRequest { return new class implements OCP\IRequest {}; }

    function pageConfig(): ConfigService { return new ConfigService(); }

    function capabilitiesManager(array $caps): OC\CapabilitiesManager {
        return new class($caps) extends OC\CapabilitiesManager {
            public function __construct(private array $caps) {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array { return $this->caps; }
        };
    }

    function missingGrantResponse(): OCP\AppFramework\Http\TemplateResponse {
        return (new PageController(
            pageRequest(),
            new AccessService(false, false),
            new AuditLogService(),
            new TemporaryAdminAccessService(false, true),
            pageConfig(),
        ))->index();
    }

    $audit = new AuditLogService();
    $ordinaryResponse = (new PageController(
        pageRequest(),
        new AccessService(false, false),
        $audit,
        new TemporaryAdminAccessService(false, false),
        pageConfig(),
    ))->index();
    assertSameValue(403, $ordinaryResponse->status(), 'An ordinary account must be denied at the main entry.');
    assertSameValue(['page.index.denied'], $audit->actions, 'The ordinary-account denial must be audited.');

    $brConfig = pageConfig();
    $brResponse = (new PageController(
        pageRequest(),
        new AccessService(true, false, true),
        new AuditLogService(),
        new TemporaryAdminAccessService(false, false),
        $brConfig,
    ))->index();
    assertSameValue(true, $brResponse->params()['can_scan'], 'A canonical BR member must receive the separate manual-scan capability.');
    assertSameValue(false, $brResponse->params()['can_manage'], 'A canonical BR member must not receive baseline or configuration rights.');
    assertSameValue(0, $brConfig->reads, 'A BR-only account must not receive administrative configuration data.');

    $audit = new AuditLogService();
    OCP\Server::$capabilitiesManager = capabilitiesManager(['flz_data_protection' => ['available' => true, 'dpo_configured' => true]]);
    $adminResponse = (new PageController(
        pageRequest(),
        new AccessService(false, false),
        $audit,
        new TemporaryAdminAccessService(false, true),
        pageConfig(),
    ))->index();
    assertSameValue(200, $adminResponse->status(), 'A native admin without a grant must reach its own safe warning.');
    assertSameValue(false, $adminResponse->params()['hasMatrixAccess'], 'The warning must not disclose matrix data.');
    assertSameValue(false, $adminResponse->params()['canManageAdminAccess'], 'Native admin status alone must not expose grant controls.');
    assertSameValue(true, $adminResponse->params()['showMissingAdminGrant'], 'The affected native admin must receive the missing-grant warning.');
    assertSameValue(false, $adminResponse->params()['showAdminAccessLink'], 'A native admin outside Datenschutzbeauftragte must not receive the grant-management link.');
    assertSameValue(['page.index.admin_access'], $audit->actions, 'The warning-only entry must be distinguishably audited.');

    $audit = new AuditLogService();
    $dpoConfig = pageConfig();
    $dpoResponse = (new PageController(
        pageRequest(),
        new AccessService(true, true, true),
        $audit,
        new TemporaryAdminAccessService(true, false),
        $dpoConfig,
    ))->index();
    assertSameValue(200, $dpoResponse->status(), 'A DPO without native admin status must reach grant management.');
    assertSameValue(true, $dpoResponse->params()['hasMatrixAccess'], 'The fixed DPO role must include matrix access.');
    assertSameValue(true, $dpoResponse->params()['canManageAdminAccess'], 'DPO grant controls must be projected.');
    assertSameValue(['scan_interval' => 'daily'], $dpoResponse->params()['config'], 'A DPO must receive the technical settings needed by the in-app settings tab.');
    assertSameValue(1, $dpoConfig->reads, 'Administrative configuration must be read exactly once for a managing account.');
    assertSameValue(false, $dpoResponse->params()['showMissingAdminGrant'], 'A non-admin DPO must not receive an irrelevant missing-grant notice.');
    assertSameValue(['page.index'], $audit->actions, 'The DPO matrix entry must use the regular authorized audit action.');

    $combinedResponse = (new PageController(
        pageRequest(),
        new AccessService(false, false),
        new AuditLogService(),
        new TemporaryAdminAccessService(true, true),
        pageConfig(),
    ))->index();
    assertSameValue(true, $combinedResponse->params()['showMissingAdminGrant'], 'The combined admin/DPO account should see its missing-grant notice.');
    assertSameValue(true, $combinedResponse->params()['showAdminAccessLink'], 'Only the same combined account should receive the direct control link.');

    // Overlay-Gating: Das Warn-Overlay darf nur erscheinen, wenn flz_data_protection mit bestätigter Datenschutzrolle verfügbar ist.
    OCP\Server::$capabilitiesManager = capabilitiesManager(['flz_data_protection' => ['available' => true, 'dpo_configured' => true]]);
    assertSameValue(true, missingGrantResponse()->params()['showMissingAdminGrant'] ?? false, 'Positiv: available+dpo_configured=true und Grant fehlt -> Warnung.');

    OCP\Server::$capabilitiesManager = capabilitiesManager([]);
    $r = missingGrantResponse();
    assertSameValue(false, $r->params()['showMissingAdminGrant'] ?? false, 'Negativ: Capability fehlt -> keine Warnung trotz fehlendem Grant.');
    assertSameValue(403, $r->status(), 'Negativ: Ohne Capability und ohne Grant bleibt der sichere Einstieg verweigert.');

    OCP\Server::$capabilitiesManager = capabilitiesManager(['flz_data_protection' => ['available' => true, 'dpo_configured' => false]]);
    assertSameValue(false, missingGrantResponse()->params()['showMissingAdminGrant'] ?? false, 'Negativ: dpo_configured=false -> keine Warnung trotz fehlendem Grant.');

    OCP\Server::$capabilitiesManager = capabilitiesManager(['flz_data_protection' => ['available' => false, 'dpo_configured' => true]]);
    assertSameValue(false, missingGrantResponse()->params()['showMissingAdminGrant'] ?? false, 'Negativ: available=false -> keine Warnung trotz fehlendem Grant.');

    OCP\Server::$capabilitiesManager = null;
    assertSameValue(false, missingGrantResponse()->params()['showMissingAdminGrant'] ?? false, 'Negativ: Capability-Zugriff wirft -> deny by default, keine Warnung trotz fehlendem Grant.');

    echo "Permission Matrix page controller admin access tests passed\n";
}
