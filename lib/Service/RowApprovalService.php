<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Model\MatrixRow;

/**
 * BR-Freigabe einzelner Matrixzeilen (direkt am Zeilen-Label schaltbar).
 *
 * Vertrag:
 * - Nur BR-Mitglieder dürfen die Freigabe setzen/entfernen (AccessService::assertCanApprove).
 * - Jede Änderung wird auditiert (Aktion row.approval mit row_key und approved).
 * - Eine DPO-Rechteänderung (grant/revoke) an einer Zeile setzt deren Freigabe zurück
 *   (reset()), damit eine geänderte Zeile nicht stillschweigend freigegeben bleibt.
 * - applyApprovals() überschreibt den abgeleiteten Status freigegebener Zeilen auf
 *   APPROVED; UNKNOWN/UNSUPPORTED bleiben unangetastet (keine Rechteausweitung).
 */
final class RowApprovalService {
    public function __construct(
        private ConfigService $config,
        private SnapshotMapper $snapshots,
        private AuditLogService $audit,
    ) {
    }

    /** @return list<string> */
    public function approvedRowKeys(): array {
        return $this->config->approvedRowKeys();
    }

    /** @return array<string,string> row_key => ISO-Zeitstempel der letzten Freigabe */
    public function approvedRowTimes(): array {
        return $this->config->approvedRowTimes();
    }

    /**
     * Rechteänderungen seit der letzten BR-Freigabe je Zeile (für das Änderungs-Overlay
     * in den Zellen). Hat eine Zeile keine Freigabe, gelten alle ihre Änderungen.
     *
     * @param list<array{row_key:string,created_at:string,...}> $changes
     * @return array<string, list<array{row_key:string,created_at:string,...}>>
     */
    public function changesSinceApprovals(array $changes): array {
        $times = $this->approvedRowTimes();
        $out = [];
        foreach ($changes as $change) {
            $key = (string)($change['row_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $approvedAt = $times[$key] ?? null;
            if ($approvedAt !== null) {
                $changeTs = strtotime((string)($change['created_at'] ?? ''));
                $approvedTs = strtotime($approvedAt);
                if ($changeTs === false || $approvedTs === false || $changeTs <= $approvedTs) {
                    continue;
                }
            }
            $out[$key][] = $change;
        }

        return $out;
    }

    /**
     * @return array{row_key:string, approved:bool, approved_row_keys:list<string>}
     * @throws ConfigValidationException bei ungültigem oder unbekanntem row_key
     */
    public function setApproval(string $rowKey, bool $approved, string $actor): array {
        $key = trim($rowKey);
        $snapshot = $this->snapshots->latest();
        $known = false;
        foreach ($snapshot?->matrix() ?? [] as $row) {
            if ($row->key() === $key) {
                $known = true;
                break;
            }
        }
        if (!$known) {
            throw new ConfigValidationException('Die Matrixzeile ist unbekannt.');
        }
        $keys = $this->config->setRowApproval($key, $approved);
        $this->audit->record('row.approval', false, $snapshot?->snapshotId(), [
            'row_key' => $key,
            'approved' => $approved,
            'actor' => $actor,
        ]);

        return ['row_key' => $key, 'approved' => $approved, 'approved_row_keys' => $keys];
    }

    /** Setzt die Freigabe einer Zeile zurück (z. B. nach DPO-Rechteänderung). */
    public function reset(string $rowKey): void {
        $this->config->setRowApproval($rowKey, false);
    }

    /**
     * @param MatrixRow[] $rows
     * @return MatrixRow[]
     */
    public function applyApprovals(array $rows): array {
        $approved = $this->approvedRowKeys();
        if ($approved === []) {
            return $rows;
        }

        return array_map(static function (MatrixRow $row) use ($approved): MatrixRow {
            if (!in_array($row->key(), $approved, true)) {
                return $row;
            }
            if (in_array($row->status(), ['UNKNOWN', 'UNSUPPORTED'], true)) {
                return $row;
            }

            return $row->withStatus('APPROVED');
        }, $rows);
    }
}
