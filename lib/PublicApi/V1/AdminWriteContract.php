<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

/**
 * Öffentlicher Verwaltungsvertrag V1 (DP-10, ADR 0003 „Erweiterung 2026-11-27“).
 *
 * Beschreibt die schreibenden Aktionen der Berechtigungsmatrix als versionierten,
 * explizit opt-in-pflichtigen Vertrag:
 * - Actor: ausschließlich die native Nextcloud-Gruppe „Datenschutzbeauftragte“
 *   (serverseitig im AccessService geprüft; nativer NC-Admin allein genügt nicht,
 *   Scan zusätzlich für BR-Mitglieder mit Scan-Recht).
 * - Pro Datendomäne genau ein Schreibendpunkt; jede Anfrage braucht opt_in = true
 *   (bool) bzw. 'true' (Form) – fehlendes oder truthy-koeriertes Opt-in wird mit
 *   HTTP 400 abgelehnt und ändert keinen Zustand.
 * - Alle Schreibendpunkte behalten CSRF-Schutz und schreiben ein app-lokales,
 *   revisionssicheres Audit (Actor, Zeitpunkt, Domäne, Alt-/Neuwert).
 * - Die Matrix bleibt read-only Projektion der nativen Berechtigungsquellen;
 *   dieser Vertrag führt keine zweite Datenwahrheit.
 */
final class AdminWriteContract {
    public const VERSION = '1.0';

    /** @var array<string,string> Domäne => Route */
    public const WRITE_ROUTES = [
        'config' => 'POST /apps/flz_permission_matrix/api/config',
        'baseline' => 'POST /apps/flz_permission_matrix/api/baseline/{snapshotId}',
        'scan' => 'POST /apps/flz_permission_matrix/api/scan',
        'admin_grant' => 'POST|DELETE /apps/flz_permission_matrix/api/admin/full-access[/{targetUid}]',
    ];

    /** @return list<string> */
    public static function domains(): array {
        return array_keys(self::WRITE_ROUTES);
    }
}
