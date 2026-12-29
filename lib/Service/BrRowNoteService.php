<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;

/**
 * BR-Notizen pro Matrixzeile (z. B. Klärungsbedarf) — getrennt von den
 * DPO-Bewertungsnotizen (CellNoteService).
 *
 * Vertrag:
 * - Nur BR-Mitglieder dürfen BR-Notizen schreiben (AccessService::assertCanApprove).
 * - Der DPO sieht BR-Notizen read-only über das Info-Icon der Zeile; umgekehrt
 *   sieht der BR die DPO-Notizen. Beide Ablagen bleiben getrennt.
 * - row_key ist der stabile Zeilenschlüssel (MatrixRow::key(), sha1-Hex).
 * - Leerer/whitespace-Text löscht die Notiz (idempotent).
 */
final class BrRowNoteService
{
    private const MAX_NOTE_LENGTH = 2000;
    private const KEY = 'br_row_notes';

    public function __construct(
        private ConfigService $config,
        private SnapshotMapper $snapshots,
        private AuditLogService $audit,
    ) {
    }

    /** @return array<string,array{note:string,updated_by:string,updated_at:string}> */
    public function all(): array {
        return $this->config->brRowNotes();
    }

    /**
     * @return array<string,array{note:string,updated_by:string,updated_at:string}>
     * @throws ConfigValidationException bei ungültigem/unbekanntem row_key oder zu langer Notiz
     */
    public function set(string $rowKey, string $note, string $userId): array {
        $key = $this->validateKnownRowKey($rowKey);
        $text = trim($note);
        if (\strlen($text) > self::MAX_NOTE_LENGTH) {
            throw new ConfigValidationException('Die Notiz darf höchstens ' . self::MAX_NOTE_LENGTH . ' Zeichen haben.');
        }
        $notes = $this->config->brRowNotes();
        if ($text === '') {
            unset($notes[$key]);
        } else {
            $notes[$key] = [
                'note' => $text,
                'updated_by' => $userId,
                'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ];
        }
        $this->config->setBrRowNotes($notes);
        $this->audit->record('row.br_note', false, $this->snapshots->latest()?->snapshotId(), [
            'row_key' => $key,
            'deleted' => $text === '',
            'actor' => $userId,
        ]);

        return $notes;
    }

    /**
     * @throws ConfigValidationException bei ungültigem row_key
     */
    public function delete(string $rowKey): bool {
        $key = $this->validateKnownRowKey($rowKey);
        $notes = $this->config->brRowNotes();
        $existed = isset($notes[$key]);
        unset($notes[$key]);
        $this->config->setBrRowNotes($notes);
        if ($existed) {
            $this->audit->record('row.br_note', false, $this->snapshots->latest()?->snapshotId(), [
                'row_key' => $key,
                'deleted' => true,
                'actor' => '',
            ]);
        }

        return $existed;
    }

    /** @throws ConfigValidationException */
    private function validateKnownRowKey(string $rowKey): string {
        $key = trim($rowKey);
        if (preg_match('/^[0-9a-f]{40}$/', $key) !== 1) {
            throw new ConfigValidationException('Die Matrixzeile ist kein gültiger row_key.');
        }
        $snapshot = $this->snapshots->latest();
        foreach ($snapshot?->matrix() ?? [] as $row) {
            if ($row->key() === $key) {
                return $key;
            }
        }
        throw new ConfigValidationException('Die Matrixzeile ist unbekannt.');
    }
}
