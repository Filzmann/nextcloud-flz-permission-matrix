<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Controller;

use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Exception\OptInMissingException;
use OCA\FlzPermissionMatrix\Exception\RightChangeNotSupportedException;
use OCA\FlzPermissionMatrix\Service\AccessService;
use OCA\FlzPermissionMatrix\Service\AdminWriteService;
use OCA\FlzPermissionMatrix\Service\AuditLogService;
use OCA\FlzPermissionMatrix\Service\RightChangeService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Rechteänderungen durch die DPO (BPM-RIGHT-CHANGE).
 *
 * Vertrag:
 * - Lesen (Liste der Änderungen im Zeitraum) ist für alle View-Berechtigten
 *   erlaubt — der BR muss beim nächsten Check prüfen können.
 * - Schreiben (grant/revoke) erfordert Manage-Recht + CSRF + explizites Opt-in
 *   (Domäne right_change) und wird auditiert sowie revisionssicher in
 *   flz_pm_right_changes festgehalten.
 */
class RightChangeController extends Controller {
    public function __construct(
        IRequest $request,
        private AccessService $access,
        private RightChangeService $rightChanges,
        private AuditLogService $auditLog,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null,
        private ?AdminWriteService $adminWrite = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function list(): DataResponse {
        return $this->respondView('api.right_changes.list', function(): array {
            $params = $this->request->getParams();
            $changes = $this->rightChanges->list(
                isset($params['from']) ? (string)$params['from'] : null,
                isset($params['to']) ? (string)$params['to'] : null,
            );
            $this->auditLog->record('api.right_changes.list');

            return ['ok' => true, 'changes' => $changes];
        });
    }

    #[NoAdminRequired]
    public function apply(): DataResponse {
        return $this->respondManage('api.right_change.apply', function(): array {
            $this->adminWrite?->assertOptIn('right_change', $this->request->getParams()['opt_in'] ?? null);
            $params = $this->request->getParams();
            $change = $this->rightChanges->apply(
                (string)($params['row_key'] ?? ''),
                (string)($params['group'] ?? ''),
                (string)($params['action'] ?? ''),
                $this->access->currentUserId(),
            );
            $this->auditLog->record(
                'api.right_change.apply',
                false,
                null,
                $this->adminWrite?->changeDetails('right_change', ['after' => $change['before_value']], ['after' => $change['after_value']]) ?? [],
            );

            return ['ok' => true, 'change' => $change];
        });
    }

    private function respondView(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanView();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('Rechteänderungs-API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Aktion konnte nicht ausgefuehrt werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    private function respondManage(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanManage();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (RightChangeNotSupportedException $e) {
            $this->auditLog->record($action . '.not_supported');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (ConfigValidationException $e) {
            $this->auditLog->record($action . '.rejected');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (OptInMissingException $e) {
            $this->auditLog->record($action . '.opt_in_missing');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('Rechteänderungs-API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Die Rechteänderung konnte nicht ausgeführt werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
