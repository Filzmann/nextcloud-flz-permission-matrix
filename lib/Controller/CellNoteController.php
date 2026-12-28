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
use OCA\FlzPermissionMatrix\Service\CellNoteService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Bewertungs-Notizen pro Matrixzeile (BPM-CELL-EDIT).
 *
 * Vertrag:
 * - Nur wer verwalten darf (AccessService::assertCanManage), darf Notizen lesen und schreiben.
 * - Schreiben erfordert explizites Opt-in (Domäne cell_note) und bleibt CSRF-geschützt.
 * - Ist-Rechte der Matrix bleiben read-only; hier liegen nur manuelle Bewertungen.
 */
class CellNoteController extends Controller {
    public function __construct(
        IRequest $request,
        private AccessService $access,
        private CellNoteService $cellNotes,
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
    public function get(): DataResponse {
        return $this->respond('api.cell_notes.get', function(): array {
            $this->auditLog->record('api.cell_notes.get');

            return ['ok' => true, 'notes' => $this->cellNotes->all()];
        });
    }

    #[NoAdminRequired]
    public function save(): DataResponse {
        return $this->respond('api.cell_note.save', function(): array {
            $this->adminWrite?->assertOptIn('cell_note', $this->request->getParams()['opt_in'] ?? null);
            $params = $this->request->getParams();
            $rowKey = (string)($params['row_key'] ?? '');
            $before = $this->cellNotes->all();
            $notes = $this->cellNotes->set($rowKey, (string)($params['note'] ?? ''), $this->access->currentUserId());
            $this->auditLog->record(
                'api.cell_note.save',
                false,
                null,
                $this->adminWrite?->changeDetails('cell_note', $before, $notes) ?? [],
            );

            return ['ok' => true, 'notes' => $notes];
        });
    }

    #[NoAdminRequired]
    public function delete(string $rowKey): DataResponse {
        return $this->respond('api.cell_note.delete', function() use ($rowKey): array {
            $this->adminWrite?->assertOptIn('cell_note', $this->request->getParams()['opt_in'] ?? null);
            $before = $this->cellNotes->all();
            $deleted = $this->cellNotes->delete($rowKey);
            $after = $this->cellNotes->all();
            $this->auditLog->record(
                'api.cell_note.delete',
                false,
                null,
                $this->adminWrite?->changeDetails('cell_note', $before, $after) + ['deleted' => $deleted],
            );

            return ['ok' => true, 'deleted' => $deleted, 'notes' => $after];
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
            $this->logger->error('Cell-Note-API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Die Notiz konnte nicht gespeichert werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
