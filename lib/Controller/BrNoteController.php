<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Controller;

use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Service\AccessService;
use OCA\FlzPermissionMatrix\Service\AuditLogService;
use OCA\FlzPermissionMatrix\Service\BrRowNoteService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * BR-Notizen pro Matrixzeile (z. B. Klärungsbedarf) — getrennt von den
 * DPO-Bewertungsnotizen (CellNoteController).
 *
 * Vertrag:
 * - Nur BR-Mitglieder dürfen BR-Notizen schreiben (AccessService::assertCanApprove);
 *   der DPO liest sie read-only über das Info-Icon der Zeile (state: br_notes).
 * - Schreiben bleibt CSRF-geschützt; es braucht kein Admin-Opt-in (kein AdminWrite-Vertrag).
 * - Ist-Rechte der Matrix bleiben read-only; hier liegen nur manuelle Klärungsvermerke.
 */
class BrNoteController extends Controller {
    public function __construct(
        IRequest $request,
        private AccessService $access,
        private BrRowNoteService $brNotes,
        private AuditLogService $auditLog,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    public function save(): DataResponse {
        return $this->respond('api.br_note.save', function(): array {
            $params = $this->request->getParams();
            $rowKey = (string)($params['row_key'] ?? '');
            $notes = $this->brNotes->set($rowKey, (string)($params['note'] ?? ''), (string)$this->access->currentUserId());

            return ['ok' => true, 'notes' => $notes];
        });
    }

    #[NoAdminRequired]
    public function delete(string $rowKey): DataResponse {
        return $this->respond('api.br_note.delete', function() use ($rowKey): array {
            $deleted = $this->brNotes->delete($rowKey);

            return ['ok' => true, 'deleted' => $deleted, 'notes' => $this->brNotes->all()];
        });
    }

    private function respond(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanApprove();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (ConfigValidationException $e) {
            $this->auditLog->record($action . '.rejected');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('BR-Notiz-API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Die Notiz konnte nicht gespeichert werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
