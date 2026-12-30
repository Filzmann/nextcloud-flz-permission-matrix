<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Db\CellNoteMapper;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;

/**
 * Bewertungs-Notizen pro Matrixzeile (BPM-CELL-EDIT).
 *
 * Vertrag:
 * - Ist-Rechte der Matrix bleiben read-only; hier werden ausschließlich
 *   manuell gepflegte Bewertungen (Notizen) gespeichert.
 * - row_key ist der stabile Zeilenschlüssel (MatrixRow::key(), sha1-Hex).
 * - Leerer/whitespace-Text löscht die Notiz (idempotent).
 */
final class CellNoteService
{
    private const MAX_NOTE_LENGTH = 2000;

    public function __construct(
        private CellNoteMapper $notes,
    ) {
    }

    /** @return array<string,array{note:string,updated_by:string,updated_at:string}> */
    public function all(): array
    {
        return $this->notes->all();
    }

    /**
     * @throws ConfigValidationException bei ungültigem row_key oder zu langer Notiz
     */
    public function set(string $rowKey, string $note, string $userId): array
    {
        $key = $this->validateRowKey($rowKey);
        $text = trim($note);
        if (\strlen($text) > self::MAX_NOTE_LENGTH) {
            throw new ConfigValidationException('Die Notiz darf höchstens ' . self::MAX_NOTE_LENGTH . ' Zeichen haben.');
        }
        if ($text === '') {
            $this->notes->deleteByRowKey($key);
        } else {
            $this->notes->upsert($key, $text, $userId);
        }

        return $this->notes->all();
    }

    /**
     * @throws ConfigValidationException bei ungültigem row_key
     */
    public function delete(string $rowKey): bool
    {
        return $this->notes->deleteByRowKey($this->validateRowKey($rowKey));
    }

    /** @throws ConfigValidationException */
    private function validateRowKey(string $rowKey): string {
        if (preg_match('/^[0-9a-f]{40}$/', $rowKey) !== 1) {
            throw new ConfigValidationException('Der Zeilenschlüssel ist ungültig.');
        }

        return $rowKey;
    }
}
