<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Controller;

use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Exception\OptInMissingException;
use OCA\FlzPermissionMatrix\Service\AccessService;
use OCA\FlzPermissionMatrix\Service\AdminWriteService;
use OCA\FlzPermissionMatrix\Service\AuditLogService;
use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Erststart-Verwaltung der kanonischen BR-Gruppen (Mitglieder, Vorsitz, Stellvertretung).
 *
 * Vertrag:
 * - Nur wer verwalten darf (AccessService::assertCanManage), sieht den Stand und darf speichern.
 * - Schreiben erfordert explizites Opt-in (Domäne config) und bleibt CSRF-geschützt
 *   (kein NoCSRFRequired am Schreibendpunkt).
 * - Die Gruppen selbst bleiben native Nextcloud-Gruppen; hier wird nur die Zuordnung konfiguriert.
 */
class BrSetupController extends Controller {
    public function __construct(
        IRequest $request,
        private AccessService $access,
        private BrGroupConfigService $brGroups,
        private AuditLogService $auditLog,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null,
        private ?AdminWriteService $adminWrite = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function get(): DataResponse {
        return $this->respond('api.br_setup.get', function(): array {
            $this->auditLog->record('api.br_setup.get');

            return [
                'ok' => true,
                'setup' => $this->brGroups->state(),
            ];
        });
    }

    #[NoAdminRequired]
    public function save(): DataResponse {
        return $this->respond('api.br_setup.save', function(): array {
            $this->adminWrite?->assertOptIn('config', $this->request->getParams()['opt_in'] ?? null);
            $params = $this->request->getParams();
            $payload = array_intersect_key($params, array_flip(['member', 'chair', 'deputy', 'roles']));
            $before = $this->brGroups->roles();
            $setup = $this->brGroups->save($payload);
            $this->auditLog->record(
                'api.br_setup.save',
                false,
                null,
                $this->adminWrite?->changeDetails('config', $before, $setup['roles']) ?? [],
            );

            return [
                'ok' => true,
                'setup' => $setup,
            ];
        });
    }

    private function respond(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanManage();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (ConfigValidationException $e) {
            $this->auditLog->record($action . '.rejected');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (OptInMissingException $e) {
            $this->auditLog->record($action . '.opt_in_missing');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('BR-Erststart-API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Die BR-Gruppen konnten nicht gespeichert werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
