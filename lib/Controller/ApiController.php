<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Controller;

use DomainException;
use InvalidArgumentException;
use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Db\ExportMapper;
use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Exception\ExportFormatNotAllowedException;
use OCA\FlzPermissionMatrix\Exception\OptInMissingException;
use OCA\FlzPermissionMatrix\Service\AccessService;
use OCA\FlzPermissionMatrix\Service\AdminWriteService;
use OCA\FlzPermissionMatrix\Service\AuditLogService;
use OCA\FlzPermissionMatrix\Service\BaselineService;
use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
use OCA\FlzPermissionMatrix\Service\CellNoteService;
use OCA\FlzPermissionMatrix\Service\DiffService;
use OCA\FlzPermissionMatrix\Service\DpoSetupService;
use OCA\FlzPermissionMatrix\Service\ExportService;
use OCA\FlzPermissionMatrix\Service\RightChangeService;
use OCA\FlzPermissionMatrix\Service\BrRowNoteService;
use OCA\FlzPermissionMatrix\Service\RowApprovalService;
use OCA\FlzPermissionMatrix\Service\ScannerService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Zweck: Duennes HTTP-Gateway fuer Matrixdaten, Scans, Baselines, Diffs und Exporte.
 *
 * Zusammenspiel:
 * - AccessService autorisiert vor jedem Service-/Mapperzugriff; die Facharbeit bleibt in den
 *   Services, AuditLogService dokumentiert jeden Ausgang.
 *
 * Vertrag:
 * - Lese- und Verwaltungswege bleiben getrennt; UI-Ausblendungen ersetzen nie die Pruefung hier.
 */
class ApiController extends Controller {
    public function __construct(
        IRequest $request,
        private AccessService $access,
        private SnapshotMapper $snapshots,
        private ScannerService $scanner,
        private BaselineService $baseline,
        private DiffService $diffs,
        private ExportService $exports,
        private ExportMapper $exportLog,
        private AuditLogService $auditLog,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null,
        private ?AdminWriteService $adminWrite = null,
        private ?BrGroupConfigService $brGroups = null,
        private ?DpoSetupService $dpoSetup = null,
        private ?CellNoteService $cellNotes = null,
        private ?RightChangeService $rightChanges = null,
        private ?RowApprovalService $rowApprovals = null,
        private ?BrRowNoteService $brNotes = null,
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
    public function state(): DataResponse {
        return $this->respondView('api.state', function(): array {
            $latest = $this->snapshots->latest();
            // BR-Freigaben werden bei jedem Aufruf erneut auf den letzten Snapshot
            // angewendet (Persistierung erst beim nächsten Scan) — sonst spiegelt
            // der Switch eine soeben gesetzte Freigabe nicht wider.
            if ($latest !== null && $this->rowApprovals !== null) {
                $latest = $latest->withMatrixAndDiff(
                    $this->rowApprovals->applyApprovals($latest->matrix()),
                    $latest->diffToBaseline(),
                    $latest->summary(),
                );
            }
            $this->auditLog->record('api.state', false, $latest?->snapshotId());

            return [
                'ok' => true,
                'snapshot' => $latest?->toArray(),
                'baseline_snapshot' => $this->baseline->currentBaselineId(),
                'can_scan' => $this->access->canScanCurrentUser(),
                'can_manage' => $this->access->canManageCurrentUser(),
                'can_approve' => $this->access->canApproveCurrentUser(),
                'approved_row_keys' => $this->access->canApproveCurrentUser() ? $this->rowApprovals?->approvedRowKeys() ?? [] : [],
                'export_formats' => $this->exports->allowedFormats(),
                'br_setup' => $this->access->canManageCurrentUser() ? $this->brGroups?->state() : null,
                'dpo_setup' => $this->access->canManageCurrentUser() ? $this->dpoSetup?->state() : null,
                // DPO-Notizen: DPO liest/bearbeitet sie, der BR sieht sie read-only (Info-Icon)
                'cell_notes' => ($this->access->canManageCurrentUser() || $this->access->canApproveCurrentUser()) ? $this->cellNotes?->all() : null,
                // BR-Notizen: BR liest/bearbeitet sie, der DPO sieht sie read-only (Info-Icon)
                'br_notes' => ($this->access->canManageCurrentUser() || $this->access->canApproveCurrentUser()) ? $this->brNotes?->all() : null,
                // Rechteänderungen seit der letzten BR-Freigabe je Zeile (Änderungs-Overlay pro Zelle)
                'row_changes' => $this->rowApprovals !== null && $this->rightChanges !== null
                    ? $this->rowApprovals->changesSinceApprovals($this->rightChanges->list(null, null))
                    : [],
                'writable_rows' => $this->access->canManageCurrentUser() ? $this->rightChanges?->writableRowKeys() : null,
            ];
        });
    }

    #[NoAdminRequired]
    public function scan(): DataResponse {
        return $this->respondScan('api.scan', function(): array {
            $this->adminWrite?->assertOptIn('scan', $this->request->getParams()['opt_in'] ?? null);
            $snapshot = $this->scanner->scan($this->access->currentUserId());
            $this->auditLog->record('api.scan', false, $snapshot->snapshotId());

            return [
                'ok' => true,
                'snapshot' => $snapshot->toArray(),
            ];
        });
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function snapshots(): DataResponse {
        return $this->respondView('api.snapshots', function(): array {
            $this->auditLog->record('api.snapshots');

            return [
                'ok' => true,
                'snapshots' => $this->snapshots->list(100),
                'baseline_snapshot' => $this->baseline->currentBaselineId(),
            ];
        });
    }

    #[NoAdminRequired]
    public function setBaseline(string $snapshotId): DataResponse {
        return $this->respondManage('api.baseline.set', function() use ($snapshotId): array {
            $this->adminWrite?->assertOptIn('baseline', $this->request->getParams()['opt_in'] ?? null);
            $snapshot = $this->baseline->setBaseline($snapshotId);
            $this->auditLog->record('api.baseline.set', false, $snapshotId);

            return [
                'ok' => true,
                'baseline' => $snapshot->toArray(),
            ];
        });
    }

    #[NoAdminRequired]
    public function clearBaseline(): DataResponse {
        return $this->respondManage('api.baseline.clear', function(): array {
            $this->adminWrite?->assertOptIn('baseline', $this->request->getParams()['opt_in'] ?? null);
            $before = ['baseline_snapshot' => $this->baseline->currentBaselineId()];
            $removed = $this->baseline->clearBaseline();
            $this->auditLog->record(
                'api.baseline.clear',
                false,
                $removed,
                $this->adminWrite?->changeDetails('baseline', $before, ['baseline_snapshot' => '']) ?? [],
            );

            return [
                'ok' => true,
                'baseline_snapshot' => '',
                'removed' => $removed,
            ];
        });
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function diff(string $snapshotA, string $snapshotB): DataResponse {
        return $this->respondView('api.diff', function() use ($snapshotA, $snapshotB): array {
            $a = $this->snapshots->find($snapshotA);
            $b = $this->snapshots->find($snapshotB);
            if ($a === null || $b === null) {
                throw new DomainException('Snapshot nicht gefunden.');
            }
            $this->auditLog->record('api.diff', false, $snapshotB, ['from' => $snapshotA]);

            return [
                'ok' => true,
                'diff' => $this->diffs->compareSnapshots($a, $b),
            ];
        });
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function exportLatest(string $format): Response {
        return $this->exportResponse($format, null);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function exportSnapshot(string $format, string $snapshotId): Response {
        return $this->exportResponse($format, $snapshotId);
    }

    private function exportResponse(string $format, ?string $snapshotId): Response {
        try {
            $this->access->assertCanView();
            $snapshot = $snapshotId === null ? $this->snapshots->latest() : $this->snapshots->find($snapshotId);
            if ($snapshot === null) {
                $this->auditLog->record('api.export.not_found');
                return new DataResponse(['ok' => false, 'message' => $this->t('Snapshot nicht gefunden.')], Http::STATUS_NOT_FOUND);
            }
            $export = $this->exports->export($snapshot, $format);
            $this->exportLog->insert($snapshot->snapshotId(), $this->access->currentUserId(), $format, $export['filename'], strlen($export['content']));
            $this->auditLog->record('api.export', true, $snapshot->snapshotId(), ['format' => $format]);

            return new DataDownloadResponse($export['content'], $export['filename'], $export['content_type']);
        } catch (ExportFormatNotAllowedException $e) {
            $this->auditLog->record('api.export.denied', false, null, ['reason' => 'format_disabled']);
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (InvalidArgumentException $e) {
            $this->auditLog->record('api.export.rejected', false, null, ['reason' => 'invalid_format']);
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (AccessDeniedException $e) {
            $this->auditLog->record('api.export.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (\Throwable $e) {
            $this->auditLog->record('api.export.failed');
            $this->logger->error('Export der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Export konnte nicht erzeugt werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    private function respondView(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanView();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (DomainException $e) {
            $this->auditLog->record($action . '.not_found');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_NOT_FOUND);
        } catch (OptInMissingException $e) {
            $this->auditLog->record($action . '.opt_in_missing');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Aktion konnte nicht ausgefuehrt werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    #[NoAdminRequired]
    public function setRowApproval(): DataResponse {
        $params = $this->request->getParams();
        $rowKey = (string)($params['row_key'] ?? '');
        $approved = filter_var($params['approved'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            $this->access->assertCanApprove();
            $result = $this->rowApprovals?->setApproval($rowKey, $approved, (string)$this->access->currentUserId());
            if ($result === null) {
                throw new \RuntimeException('RowApprovalService nicht verfügbar.');
            }

            return new DataResponse(['ok' => true] + $result);
        } catch (AccessDeniedException $e) {
            $this->auditLog->record('api.row_approval.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (ConfigValidationException $e) {
            $this->auditLog->record('api.row_approval.invalid');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record('api.row_approval.failed');
            $this->logger->error('Freigabe der Matrixzeile fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Freigabe konnte nicht geändert werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    private function respondManage(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanManage();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (DomainException $e) {
            $this->auditLog->record($action . '.not_found');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_NOT_FOUND);
        } catch (OptInMissingException $e) {
            $this->auditLog->record($action . '.opt_in_missing');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('API der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Aktion konnte nicht ausgefuehrt werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    private function respondScan(string $action, callable $callback): DataResponse {
        try {
            $this->access->assertCanScan();

            return new DataResponse($callback());
        } catch (AccessDeniedException $e) {
            $this->auditLog->record($action . '.denied');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_FORBIDDEN);
        } catch (OptInMissingException $e) {
            $this->auditLog->record($action . '.opt_in_missing');
            return new DataResponse(['ok' => false, 'message' => $this->t($e->getMessage())], Http::STATUS_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->auditLog->record($action . '.failed');
            $this->logger->error('Scan der Berechtigungsmatrix fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => $this->t('Scan konnte nicht ausgeführt werden.')], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
