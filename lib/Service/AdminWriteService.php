<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\Exception\OptInMissingException;

/**
 * Zweck: Versionierter öffentlicher Verwaltungsvertrag (V1) für schreibende Matrix-Aktionen
 * gemäß ADR 0003 „Erweiterung 2026-11-27" (DP-10).
 *
 * Vertrag:
 * - Jede schreibende Aktion gehört zu genau einer Domäne (config, baseline, scan, admin_grant).
 * - Ohne explizites Opt-in (bool true bzw. 'true' – keine truthy-Koercion) wird nichts ausgeführt.
 * - Die Autorisierung (Datenschutzbeauftragte bzw. Scan-Recht) bleibt serverseitig im
 *   AccessService und wird hier nicht ersetzt.
 * - Die Matrix bleibt read-only Projektion; dieser Vertrag führt keine zweite Datenwahrheit.
 */
final class AdminWriteService {
    public const CONTRACT_VERSION = '1.0';
    public const DOMAINS = ['config', 'baseline', 'scan', 'admin_grant', 'cell_note', 'right_change'];

    /**
     * @throws OptInMissingException bei unbekannter Domäne oder fehlendem/nicht explizitem Opt-in
     */
    public function assertOptIn(string $domain, mixed $rawOptIn): void {
        if (!in_array($domain, self::DOMAINS, true)) {
            throw new OptInMissingException('Unbekannte Verwaltungsdomäne.');
        }
        if ($rawOptIn !== true && $rawOptIn !== 'true') {
            throw new OptInMissingException('Für diese Verwaltungsaktion ist ein explizites Opt-in erforderlich.');
        }
    }

    /** @return array<string,mixed> Audit-Details mit Domäne und Alt-/Neuwerten der geänderten Felder */
    public function changeDetails(string $domain, array $before, array $after): array {
        $changes = [];
        foreach ($after as $key => $newValue) {
            $oldValue = $before[$key] ?? null;
            if ($oldValue !== $newValue) {
                $changes[(string)$key] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        return ['domain' => $domain, 'changes' => $changes];
    }
}
