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
 *
 * Additiv 2026-12-19 (DP-10 Lifecycle, ADR 0003): Die Domäne `baseline` führt
 * neben Anlegen/Ändern (POST) nun auch das Entfernen (DELETE
 * /apps/flz_permission_matrix/api/baseline). Version und Domänenliste bleiben
 * V1-kompatibel (ADR 0005: nur additive Erweiterungen öffentlicher APIs); die
 * Demo-Pack-Schreibendpunkte (DC-01) bleiben bewusst außerhalb dieses Vertrags.
 *
 * Additiv 2026-12-28 (BPM-DPO-FIRSTSTART): Die Domäne `config` führt neben
 * POST /api/config nun auch POST /api/dpo-setup (DPO-Rolle beim Erststart:
 * vorhandene Gruppe pinnen, kanonische Gruppe spawnen oder „Später
 * einrichten“). Weiterhin V1-kompatibel und opt-in-pflichtig.
 *
 * Additiv 2026-12-28 (BPM-CELL-EDIT): Neue Domäne `cell_note` für
 * Bewertungs-Notizen pro Matrixzeile (POST /api/cell-note, DELETE
 * /api/cell-note/{rowKey}). Ist-Rechte bleiben read-only; der Vertrag bleibt
 * V1-kompatibel.
 *
 * Additiv 2026-12-29 (BPM-RIGHT-CHANGE): Neue Domäne `right_change` für
 * DPO-Rechteänderungen (POST /api/right-change: grant/revoke je Matrixzeile
 * und Gruppe über einen Writer der Rechtequelle). Jede Änderung wird
 * revisionssicher festgehalten (flz_pm_right_changes), damit der BR sie im
 * Überprüfungszeitraum prüfen kann. Der Vertrag bleibt V1-kompatibel.
 *
 * Additiv 2026-12-31 (BPM-RIGHT-CHANGE-DURCHREICHUNG): Apps, die Detail-Rechte
 * über einen PermissionProvider liefern, können zusätzlich einen
 * PermissionChangeHandler über das RegisterPermissionChangeHandlersEvent
 * registrieren (Fähigkeit `right-change`, appId der eigenen App). Der
 * ProviderDelegatingWriter reicht grant/revoke solcher Zeilen an den Handler
 * der liefernden App durch; Zeilen ohne Handler bleiben read-only. Der Vertrag
 * bleibt V1-kompatibel (nur additive Schnittstellen).
 *
 * Additiv 2026-12-31 (Detail-Stufe): Das optionale Unter-Interface
 * `DetailedPermissionChangeHandler` ergänzt supportsDetailed/grantDetailed/
 * revokeDetailed mit objectType und Permission-Key (MatrixRow.permissionType),
 * damit Apps Zeilen identifizieren können, die sich ein Objekt-Label teilen.
 * Der interne RightWriterInterface::grant/revoke erhält dafür optionale
 * Kontextparameter (abwärtskompatibel).
 */
final class AdminWriteContract {
    public const VERSION = '1.0';

    /** @var array<string,string> Domäne => Route */
    public const WRITE_ROUTES = [
        'config' => 'POST /apps/flz_permission_matrix/api/config | POST /apps/flz_permission_matrix/api/dpo-setup',
        'baseline' => 'POST /apps/flz_permission_matrix/api/baseline/{snapshotId} | DELETE /apps/flz_permission_matrix/api/baseline',
        'scan' => 'POST /apps/flz_permission_matrix/api/scan',
        'admin_grant' => 'POST|DELETE /apps/flz_permission_matrix/api/admin/full-access[/{targetUid}]',
        'cell_note' => 'POST /apps/flz_permission_matrix/api/cell-note | DELETE /apps/flz_permission_matrix/api/cell-note/{rowKey}',
        'right_change' => 'POST /apps/flz_permission_matrix/api/right-change',
    ];

    /** @return list<string> */
    public static function domains(): array {
        return array_keys(self::WRITE_ROUTES);
    }
}
