<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

/**
 * Kanonische Operation einer Berechtigungsregel (PublicApi V1).
 *
 * Vertrag:
 * - Genau vier Operationen: read, write, execute, delete (lesen, schreiben, ausfuehren, loeschen).
 * - tryFrom() mappt Legacy-/Freitext-Werte kanonisch; unbekannte Werte liefern null (fail-closed),
 *   damit keine Fantasie-Operation als Berechtigung interpretiert wird.
 */
enum PermissionOperation: string {
    case Read = 'read';
    case Write = 'write';
    case Execute = 'execute';
    case Delete = 'delete';

    private const LEGACY_MAP = [
        'read' => self::Read,
        'see' => self::Read,
        'view' => self::Read,
        'lesen' => self::Read,
        'write' => self::Write,
        'edit' => self::Write,
        'create' => self::Write,
        'update' => self::Write,
        'schreiben' => self::Write,
        'execute' => self::Execute,
        'run' => self::Execute,
        'ausführen' => self::Execute,
        'delete' => self::Delete,
        'remove' => self::Delete,
        'löschen' => self::Delete,
    ];

    public function label(): string {
        return match ($this) {
            self::Read => 'lesen',
            self::Write => 'schreiben',
            self::Execute => 'ausführen',
            self::Delete => 'löschen',
        };
    }

    /** Mappt Legacy-/Freitext-Werte kanonisch; unbekannte Werte liefern null (fail-closed). */
    public static function fromString(string $value): ?self {
        return self::LEGACY_MAP[strtolower(trim($value))] ?? null;
    }
}
