<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

/**
 * Kanonischer Geltungsbereich einer Berechtigungsregel (PublicApi V1).
 *
 * Vertrag:
 * - Genau drei Scopes: own, group, foreign (eigene, gruppe, fremde Objekte/Daten).
 * - tryFrom() mappt Legacy-/Freitext-Werte kanonisch; unbekannte Werte liefern null (fail-closed).
 */
enum PermissionScope: string {
    case Own = 'own';
    case Group = 'group';
    case Foreign = 'foreign';

    private const LEGACY_MAP = [
        'own' => self::Own,
        'self' => self::Own,
        'eigene' => self::Own,
        'group' => self::Group,
        'team' => self::Group,
        'gruppe' => self::Group,
        'foreign' => self::Foreign,
        'other' => self::Foreign,
        'fremde' => self::Foreign,
    ];

    public function label(): string {
        return match ($this) {
            self::Own => 'eigene',
            self::Group => 'gruppe',
            self::Foreign => 'fremde',
        };
    }

    /** Mappt Legacy-/Freitext-Werte kanonisch; unbekannte Werte liefern null (fail-closed). */
    public static function fromString(string $value): ?self {
        return self::LEGACY_MAP[strtolower(trim($value))] ?? null;
    }
}
