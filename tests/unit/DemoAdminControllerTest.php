<?php

declare(strict_types=1);

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        class Controller { public function __construct(string $appName, \OCP\IRequest $request) {} }
    }
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_BAD_REQUEST = 400;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_INTERNAL_SERVER_ERROR = 500;
        }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(JSONResponse::class)) {
        final class JSONResponse {
            public function __construct(public array $data = [], public int $status = 200) {}
            public function getData(): array { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest {}
    }
    if (!interface_exists(IUser::class)) {
        interface IUser { public function getUID(): string; }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isAdmin(string $uid): bool; }
    }
    if (!interface_exists(IL10N::class)) {
        interface IL10N { public function t(string $text, array $parameters = []): string; }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function error(string|\Stringable $message, array $context = []): void; }
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace OCA\FlzPermissionMatrix\Service {
    class PermissionMatrixDemoPackService {
            public int $installCalls = 0;
            public int $cleanupCalls = 0;
            public bool $throwOnInstall = false;
            public bool $throwOnCleanup = false;
            public function install(): array {
                $this->installCalls++;
                if ($this->throwOnInstall) throw new \RuntimeException('Demo-Registry beschädigt.');
                return ['packId' => 'flz_permission_matrix-demo', 'groups' => ['BR-Vorsitzende', 'BR-Mitglieder'], 'accounts' => ['createdUsers' => 2, 'reusedUsers' => 0, 'createdGroups' => 1]];
            }
            public function cleanup(): array {
                $this->cleanupCalls++;
                if ($this->throwOnCleanup) throw new \RuntimeException('Demo-Registry beschädigt.');
                return ['packId' => 'flz_permission_matrix-demo', 'deletedUsers' => 2, 'deletedGroups' => 1, 'keptGroups' => []];
            }
    }
}

namespace {
    use OCA\FlzPermissionMatrix\Controller\DemoAdminController;
    use OCA\FlzPermissionMatrix\Service\PermissionMatrixDemoPackService;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;

    final class DemoAdminTestRequest implements IRequest {}

    final class DemoAdminTestUser implements IUser {
        public function __construct(private string $uid) {}
        public function getUID(): string { return $this->uid; }
    }

    final class DemoAdminTestSession implements IUserSession {
        public function __construct(private ?IUser $user) {}
        public function getUser(): ?IUser { return $this->user; }
    }

    final class DemoAdminTestGroups implements IGroupManager {
        /** @param array<string, bool> $admins */
        public function __construct(private array $admins) {}
        public function isAdmin(string $uid): bool { return $this->admins[$uid] ?? false; }
    }

    final class DemoAdminTestLogger implements LoggerInterface {
        public array $errors = [];
        public function error(string|\Stringable $message, array $context = []): void { $this->errors[] = (string)$message; }
    }

    $adminSession = new DemoAdminTestSession(new DemoAdminTestUser('admin'));
    $adminGroups = new DemoAdminTestGroups(['admin' => true]);
    $userSession = new DemoAdminTestSession(new DemoAdminTestUser('user'));
    $anonSession = new DemoAdminTestSession(null);

    // 403: Nicht-Admin und anonyme Sitzung duerfen weder installieren noch bereinigen.
    foreach ([['user', $userSession], ['anon', $anonSession]] as [$label, $session]) {
        $pack = new PermissionMatrixDemoPackService();
        $controller = new DemoAdminController(new DemoAdminTestRequest(), $session, $adminGroups, $pack, new DemoAdminTestLogger());
        $response = $controller->install(true);
        assertSameValue(403, $response->getStatus(), "install() muss ohne Admin-Status 403 liefern ({$label}).");
        $response = $controller->cleanup(true);
        assertSameValue(403, $response->getStatus(), "cleanup() muss ohne Admin-Status 403 liefern ({$label}).");
        assertSameValue(0, $pack->installCalls + $pack->cleanupCalls, "Verweigerte Anfragen duerfen den Pack nicht ausfuehren ({$label}).");
    }

    // 400: Admin ohne ausdrueckliche Bestätigung.
    $pack = new PermissionMatrixDemoPackService();
    $controller = new DemoAdminController(new DemoAdminTestRequest(), $adminSession, $adminGroups, $pack, new DemoAdminTestLogger());
    foreach ([false, 'true', 1, null] as $confirmed) {
        assertSameValue(400, $controller->install($confirmed)->getStatus(), 'install() ohne confirmed===true muss 400 liefern.');
        assertSameValue(400, $controller->cleanup($confirmed)->getStatus(), 'cleanup() ohne confirmed===true muss 400 liefern.');
    }
    assertSameValue(0, $pack->installCalls + $pack->cleanupCalls, 'Unbestaetigte Anfragen duerfen den Pack nicht ausfuehren.');

    // 200: Admin mit confirmed===true.
    $pack = new PermissionMatrixDemoPackService();
    $logger = new DemoAdminTestLogger();
    $controller = new DemoAdminController(new DemoAdminTestRequest(), $adminSession, $adminGroups, $pack, $logger);
    $installResponse = $controller->install(true);
    assertSameValue(200, $installResponse->getStatus(), 'install() muss als Admin mit Bestätigung 200 liefern.');
    assertSameValue('flz_permission_matrix-demo', $installResponse->getData()['result']['packId'], 'install() muss das fachliche Ergebnis des Packs liefern.');
    $cleanupResponse = $controller->cleanup(true);
    assertSameValue(200, $cleanupResponse->getStatus(), 'cleanup() muss als Admin mit Bestätigung 200 liefern.');
    assertSameValue(2, $cleanupResponse->getData()['result']['deletedUsers'], 'cleanup() muss das fachliche Ergebnis des Packs liefern.');
    assertSameValue(1, $pack->installCalls, 'install() muss genau einmal ausgefuehrt werden.');
    assertSameValue(1, $pack->cleanupCalls, 'cleanup() muss genau einmal ausgefuehrt werden.');
    assertSameValue([], $logger->errors, 'Erfolgreiche Demo-Aktionen duerfen nicht als Fehler geloggt werden.');

    // 500: Pack-Fehler werden geloggt und maskiert.
    $pack = new PermissionMatrixDemoPackService();
    $pack->throwOnInstall = true;
    $pack->throwOnCleanup = true;
    $logger = new DemoAdminTestLogger();
    $controller = new DemoAdminController(new DemoAdminTestRequest(), $adminSession, $adminGroups, $pack, $logger);
    assertSameValue(500, $controller->install(true)->getStatus(), 'Ein Pack-Fehler muss als 500 gemeldet werden.');
    assertSameValue(500, $controller->cleanup(true)->getStatus(), 'Ein Pack-Fehler muss als 500 gemeldet werden.');
    assertSameValue(2, count($logger->errors), 'Pack-Fehler muessen geloggt werden.');
    $errorPayload = json_encode($logger->errors);
    if (str_contains((string)$errorPayload, 'Demo-Registry beschädigt')) {
        throw new RuntimeException('Fehlermeldungen duerfen keine internen Details nach aussen tragen.');
    }

    echo 'DemoAdminController tests passed' . PHP_EOL;
}
