<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Db\RightChangeMapper;
use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCA\FlzPermissionMatrix\Exception\RightChangeNotSupportedException;
use OCP\IDBConnection;

/**
 * Dokumentierte Rechteänderungen (BPM-RIGHT-CHANGE).
 *
 * Vertrag:
 * - Jede DPO-Änderung (grant/revoke) wird vor der Ausführung einem Writer der
 *   Registry zugeordnet; ohne Writer wird strukturiert abgelehnt und nichts
 *   geändert. Jede erfolgreiche Änderung wird revisionssicher in
 *   flz_pm_right_changes festgehalten (Vorher/Nachher, Actor, Zeitstempel), damit
 *   der BR Grant→Revoke-Sequenzen im Überprüfungszeitraum prüfen kann.
 */
final class RightChangeService {
    public const ACTION_GRANT = 'grant';
    public const ACTION_REVOKE = 'revoke';

    public function __construct(
        private SnapshotMapper $snapshots,
        private RightWriterRegistry $writers,
        private RightChangeMapper $changes,
        private IDBConnection $db,
        private ?RowApprovalService $approvals = null,
    ) {
    }

    /**
     * @return array{row_key:string,app_id:string,object_type:string,object:string,group_key:string,action:string,before_value:string,after_value:string,actor:string,created_at:string}
     * @throws ConfigValidationException bei ungültigen Eingaben oder unbekannter Zeile
     * @throws RightChangeNotSupportedException wenn kein Writer für die Zeile zuständig ist
     */
    public function apply(string $rowKey, string $group, string $action, string $actor): array {
        $key = $this->validateRowKey($rowKey);
        $group = trim($group);
        if ($group === '') {
            throw new ConfigValidationException('Die Gruppe darf nicht leer sein.');
        }
        if (!in_array($action, [self::ACTION_GRANT, self::ACTION_REVOKE], true)) {
            throw new ConfigValidationException('Die Aktion ist ungültig.');
        }
        $row = $this->resolveRow($key);
        $writer = $this->writers->writerFor($row->objectType(), $row->objectName(), $row->appId());
        if ($writer === null) {
            throw new RightChangeNotSupportedException('Für diese Matrixzeile ist kein Schreib-Writer freigegeben.');
        }
        // Writer und Audit-Insert laufen atomar: Der Writer schreibt native AppConfig
        // derselben DB-Verbindung — schlägt der Audit-Insert fehl, wird beides zurückgerollt.
        $this->db->beginTransaction();
        try {
            $result = $action === self::ACTION_GRANT
                ? $writer->grant($row->objectName(), $row->appId(), $group, $row->objectType(), $row->permissionType())
                : $writer->revoke($row->objectName(), $row->appId(), $group, $row->objectType(), $row->permissionType());
            $change = [
                'row_key' => $key,
                'app_id' => $row->appId(),
                'object_type' => $row->objectType(),
                'object' => $row->objectName(),
                'group_key' => $group,
                'action' => $action,
                'before_value' => $result['before'],
                'after_value' => $result['after'],
                'actor' => $actor,
                'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ];
            $this->changes->insert($change);
            // DPO-Änderung setzt die BR-Freigabe der betroffenen Zeile zurück
            $this->approvals?->reset($key);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $change;
    }

    /**
     * @return list<array{row_key:string,app_id:string,object_type:string,object:string,group_key:string,action:string,before_value:string,after_value:string,actor:string,created_at:string}>
     */
    public function list(?string $from, ?string $to): array {
        return $this->changes->listBetween($from, $to);
    }

    /** @return list<string> row_keys der neuesten Matrixzeilen mit freigegebenem Writer */
    public function writableRowKeys(): array {
        $snapshot = $this->snapshots->latest();
        if ($snapshot === null) {
            return [];
        }
        $keys = [];
        foreach ($snapshot->matrix() as $row) {
            if ($this->writers->writerFor($row->objectType(), $row->objectName(), $row->appId()) !== null) {
                $keys[] = $row->key();
            }
        }

        return $keys;
    }

    private function resolveRow(string $rowKey): \OCA\FlzPermissionMatrix\Model\MatrixRow {
        $snapshot = $this->snapshots->latest();
        if ($snapshot !== null) {
            foreach ($snapshot->matrix() as $row) {
                if ($row->key() === $rowKey) {
                    return $row;
                }
            }
        }
        throw new ConfigValidationException('Die Matrixzeile ist unbekannt.');
    }

    /** @throws ConfigValidationException */
    private function validateRowKey(string $rowKey): string {
        if (preg_match('/^[0-9a-f]{40}$/', $rowKey) !== 1) {
            throw new ConfigValidationException('Der Zeilenschlüssel ist ungültig.');
        }

        return $rowKey;
    }
}
