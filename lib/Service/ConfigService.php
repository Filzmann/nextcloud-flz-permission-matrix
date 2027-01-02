<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
use OCP\IAppConfig;

/**
 * Zweck: Zentralisiert sichere Defaults, Normalisierung und Persistenz der App-Konfiguration.
 *
 * Zusammenspiel:
 * - ScannerService nutzt Scan-/Retention-Regeln und ExportService die serverseitig erzwungene
 *   Format-Allowlist. Identitäten und App-Rechte sind ausdrücklich keine Konfiguration.
 */
class ConfigService {
    private const DEFAULT_EXPORT_FORMATS = ['md', 'csv', 'json', 'html', 'apps-csv', 'apps-pdf'];
    public const KNOWN_EXPORT_FORMATS = ['md', 'csv', 'json', 'html', 'apps-csv', 'apps-pdf'];
    private const DEFAULT_RETENTION_DAYS = 180;
    private const MAX_RETENTION_DAYS = 3650;

    public function __construct(
        private IAppConfig $config,
    ) {
    }

    public function scanInterval(): string {
        $interval = $this->config->getValueString(Application::APP_ID, 'scan_interval', 'daily', true);

        return in_array($interval, ['hourly', 'daily', 'weekly'], true) ? $interval : 'daily';
    }

    public function baselineSnapshot(): string {
        return $this->config->getValueString(Application::APP_ID, 'baseline_snapshot', '', true);
    }

    /**
     * Per BR-Freigabe markierte Matrixzeilen (row_keys), als JSON-Liste in AppConfig.
     * @return list<string>
     */
    public function approvedRowKeys(): array {
        $raw = $this->config->getValueString(Application::APP_ID, 'approved_row_keys', '', true);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, 'is_string'));
    }

    /**
     * Setzt oder entfernt die BR-Freigabe einer Matrixzeile (idempotent).
     * Beim Setzen wird der Freigabezeitpunkt mitgespeichert (approved_row_times),
     * damit Änderungen seit der letzten Freigabe bestimmbar sind.
     * @return list<string> die neue Liste freigegebener row_keys
     */
    public function setRowApproval(string $rowKey, bool $approved): array {
        $key = trim($rowKey);
        if ($key === '' || strlen($key) > 190) {
            throw new ConfigValidationException('Die Matrixzeile ist kein gültiger row_key.');
        }
        $keys = $this->approvedRowKeys();
        $keys = array_values(array_filter($keys, static fn(string $k): bool => $k !== $key));
        $times = $this->approvedRowTimes();
        unset($times[$key]);
        if ($approved) {
            $keys[] = $key;
            $times[$key] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
        }
        sort($keys, SORT_STRING);
        $this->config->setValueString(Application::APP_ID, 'approved_row_keys', (string)json_encode($keys), true);
        $this->config->setValueString(Application::APP_ID, 'approved_row_times', (string)json_encode($times), true);

        return $keys;
    }

    /** @return array<string,array{note:string,updated_by:string,updated_at:string}> BR-Notizen je row_key */
    public function brRowNotes(): array {
        $raw = $this->config->getValueString(Application::APP_ID, 'br_row_notes', '', true);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $notes = [];
        foreach ($decoded as $key => $note) {
            if (is_string($key) && is_array($note) && isset($note['note']) && is_string($note['note'])) {
                $notes[$key] = [
                    'note' => $note['note'],
                    'updated_by' => (string)($note['updated_by'] ?? ''),
                    'updated_at' => (string)($note['updated_at'] ?? ''),
                ];
            }
        }

        return $notes;
    }

    /** @param array<string,array{note:string,updated_by:string,updated_at:string}> $notes */
    public function setBrRowNotes(array $notes): void {
        $this->config->setValueString(Application::APP_ID, 'br_row_notes', (string)json_encode($notes), true);
    }

    /** @return array<string,string> row_key => ISO-Zeitstempel der letzten Freigabe */
    public function approvedRowTimes(): array {
        $raw = $this->config->getValueString(Application::APP_ID, 'approved_row_times', '', true);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_filter($decoded, 'is_string');
    }

    public function setBaselineSnapshot(string $snapshotId): void {
        $this->config->setValueString(Application::APP_ID, 'baseline_snapshot', $snapshotId, true);
    }

    public function strictMode(): bool {
        return $this->config->getValueBool(Application::APP_ID, 'strict_mode', true, true);
    }

    public function includeUsers(): bool {
        return $this->config->getValueBool(Application::APP_ID, 'include_users', false, true);
    }

    public function redactPaths(): bool {
        return $this->config->getValueBool(Application::APP_ID, 'redact_paths', true, true);
    }

    public function includeShareMetadata(): bool {
        return $this->config->getValueBool(Application::APP_ID, 'include_share_metadata', false, true);
    }

    public function exportFormats(): array {
        return $this->normalizeFormats(
            $this->config->getValueArray(Application::APP_ID, 'export_formats', self::DEFAULT_EXPORT_FORMATS, true)
        );
    }

    public function retention(): int {
        $retention = $this->config->getValueInt(Application::APP_ID, 'retention', 50, true);

        return max(1, min(500, $retention));
    }

    public function exportMetadataRetentionDays(): int {
        return $this->retentionDays('export_metadata_retention_days');
    }

    public function auditRetentionDays(): int {
        return $this->retentionDays('audit_retention_days');
    }

    /**
     * App-lokale kanonische BR-Gruppen (Mitglieder/Vorsitz/Stellvertretung).
     * Quelle: First-Start-Seite; leer = nicht app-lokal konfiguriert.
     *
     * @return array{member:string,chair:string,deputy:string}
     */
    public function brGroups(): array {
        return [
            'member' => $this->config->getValueString(Application::APP_ID, 'br_group_member', '', true),
            'chair' => $this->config->getValueString(Application::APP_ID, 'br_group_chair', '', true),
            'deputy' => $this->config->getValueString(Application::APP_ID, 'br_group_deputy', '', true),
        ];
    }

    /**
     * @param array{member?:string,chair?:string,deputy?:string} $roles
     * @return array{member:string,chair:string,deputy:string}
     * @throws ConfigValidationException bei ungültigem Gruppen-ID-Format
     */
    public function saveBrGroups(array $roles): array {
        $normalized = [];
        foreach (['member', 'chair', 'deputy'] as $role) {
            $value = trim((string)($roles[$role] ?? ''));
            if ($value !== '' && !self::isValidGroupIdFormat($value)) {
                throw new ConfigValidationException('BR-Gruppe für Rolle ' . $role . ' ist kein gültiger Gruppenname.');
            }
            $normalized[$role] = $value;
        }
        $this->config->setValueString(Application::APP_ID, 'br_group_member', $normalized['member'], true);
        $this->config->setValueString(Application::APP_ID, 'br_group_chair', $normalized['chair'], true);
        $this->config->setValueString(Application::APP_ID, 'br_group_deputy', $normalized['deputy'], true);

        return $this->brGroups();
    }

    /**
     * Frei definierbare fachliche Rollen (z. B. Schichtdisponent, Pflegefachkraft)
     * als Rolle => Gruppen-ID. member/chair/deputy bleiben separat gepinnt.
     *
     * @return array<string,string>
     */
    public function customRoles(): array {
        $raw = $this->config->getValueArray(Application::APP_ID, 'br_roles', [], true);
        $roles = [];
        foreach ($raw as $role => $groupId) {
            if (is_string($role) && trim($role) !== '' && is_string($groupId)) {
                $roles[trim($role)] = trim($groupId);
            }
        }

        return $roles;
    }

    /**
     * @param array<string,string> $roles Rolle => Gruppen-ID (nur app-lokal gepinnte, bestehende Gruppen)
     * @return array<string,string>
     * @throws ConfigValidationException bei ungültigem Rollen-Schlüssel oder Gruppen-ID-Format
     */
    public function saveCustomRoles(array $roles): array {
        $normalized = [];
        foreach ($roles as $role => $groupId) {
            $roleKey = trim((string)$role);
            if ($roleKey === '' || in_array($roleKey, ['member', 'chair', 'deputy'], true)) {
                throw new ConfigValidationException('Ungültiger Rollen-Schlüssel: ' . $roleKey);
            }
            $value = trim((string)$groupId);
            if ($value !== '' && !self::isValidGroupIdFormat($value)) {
                throw new ConfigValidationException('Gruppe für Rolle ' . $roleKey . ' ist kein gültiger Gruppenname.');
            }
            if ($value !== '') {
                $normalized[$roleKey] = $value;
            }
        }
        ksort($normalized);
        $this->config->setValueArray(Application::APP_ID, 'br_roles', $normalized, true);

        return $normalized;
    }

    /**
     * App-lokal gepinnte DPO-Gruppe (Erststart); leer = nicht gepinnt, dann gilt
     * die kanonische Gruppe, sofern sie existiert.
     */
    public function dpoGroup(): string {
        return $this->config->getValueString(Application::APP_ID, 'dpo_group', '', true);
    }

    /** @throws ConfigValidationException bei ungültigem Gruppen-ID-Format */
    public function setDpoGroup(string $groupId): void {
        $value = trim($groupId);
        if ($value !== '' && !self::isValidGroupIdFormat($value)) {
            throw new ConfigValidationException('Die DPO-Gruppe ist kein gültiger Gruppenname.');
        }
        $this->config->setValueString(Application::APP_ID, 'dpo_group', $value, true);
    }

    /** Erststart abgeschlossen, sobald einmal gespeichert oder ausdrücklich verschoben wurde. */
    public function firstStartDone(): bool {
        return $this->config->getValueBool(Application::APP_ID, 'first_start_done', false, true);
    }

    public function markFirstStartDone(): void {
        $this->config->setValueBool(Application::APP_ID, 'first_start_done', true, true);
    }

    /** Gemeinsame Formatprüfung für Gruppen-IDs (AppConfig und Organisationsvertrag). */
    public static function isValidGroupIdFormat(string $groupId): bool {
        $characters = preg_match_all('/./us', $groupId, $matches);

        return $groupId !== ''
            && $characters !== false
            && $characters <= 64
            && preg_match('/[\x00-\x1F\x7F]/u', $groupId) !== 1;
    }

    public function toArray(): array {
        return [
            'scan_interval' => $this->scanInterval(),
            'baseline_snapshot' => $this->baselineSnapshot(),
            'strict_mode' => $this->strictMode(),
            'include_users' => $this->includeUsers(),
            'redact_paths' => $this->redactPaths(),
            'include_share_metadata' => $this->includeShareMetadata(),
            'export_formats' => $this->exportFormats(),
            'retention' => $this->retention(),
            'export_metadata_retention_days' => $this->exportMetadataRetentionDays(),
            'audit_retention_days' => $this->auditRetentionDays(),
            'br_groups' => $this->brGroups(),
        ];
    }

    public function save(array $payload): array {
        $validated = $this->validatePayload($payload);

        $this->config->setValueString(Application::APP_ID, 'scan_interval', $validated['scan_interval'], true);
        $this->config->setValueBool(Application::APP_ID, 'strict_mode', $validated['strict_mode'], true);
        $this->config->setValueBool(Application::APP_ID, 'include_users', $validated['include_users'], true);
        $this->config->setValueBool(Application::APP_ID, 'redact_paths', $validated['redact_paths'], true);
        $this->config->setValueBool(Application::APP_ID, 'include_share_metadata', $validated['include_share_metadata'], true);
        $this->setStringList('export_formats', $validated['export_formats']);
        $this->config->setValueInt(Application::APP_ID, 'retention', $validated['retention'], true);
        $this->config->setValueInt(Application::APP_ID, 'export_metadata_retention_days', $validated['export_metadata_retention_days'], true);
        $this->config->setValueInt(Application::APP_ID, 'audit_retention_days', $validated['audit_retention_days'], true);

        return $this->toArray();
    }

    public function metadata(): array {
        return [
            'redacted' => $this->redactPaths(),
            'include_users' => $this->includeUsers(),
            'include_share_metadata' => $this->includeShareMetadata(),
            'strict_mode' => $this->strictMode(),
        ];
    }

    private function stringList(string $key, array $default): array {
        $value = $this->config->getValueArray(Application::APP_ID, $key, $default, true);

        return $this->normalizeStringList($value);
    }

    private function retentionDays(string $key): int {
        $days = $this->config->getValueInt(Application::APP_ID, $key, self::DEFAULT_RETENTION_DAYS, true);

        return max(1, min(self::MAX_RETENTION_DAYS, $days));
    }

    private function setStringList(string $key, array|string $value): void {
        $this->config->setValueArray(Application::APP_ID, $key, $this->normalizeStringList($value), true);
    }

    private function normalizeStringList(array|string $value): array {
        if (is_string($value)) {
            $value = preg_split('/[,\n\r]+/', $value) ?: [];
        }

        $items = array_map(static fn($item): string => trim((string)$item), $value);
        $items = array_values(array_unique(array_filter($items, static fn(string $item): bool => $item !== '')));
        sort($items, SORT_NATURAL | SORT_FLAG_CASE);

        return $items;
    }

    private function normalizeFormats(array|string $value): array {
        $formats = array_map('strtolower', $this->normalizeStringList($value));
        $formats = array_values(array_unique($formats));
        sort($formats, SORT_NATURAL | SORT_FLAG_CASE);
        $allowed = ['md', 'csv', 'json', 'html'];
        $formats = array_values(array_filter($formats, static fn(string $format): bool => in_array($format, $allowed, true)));

        return $formats === [] ? self::DEFAULT_EXPORT_FORMATS : $formats;
    }

    private function validatePayload(array $payload): array {
        $interval = $payload['scan_interval'] ?? 'daily';
        if (!is_string($interval) || !in_array($interval, ['hourly', 'daily', 'weekly'], true)) {
            throw new ConfigValidationException('Scan-Intervall muss hourly, daily oder weekly sein.');
        }

        $formats = $this->normalizeStringList($payload['export_formats'] ?? self::DEFAULT_EXPORT_FORMATS);
        $formats = array_values(array_unique(array_map('strtolower', $formats)));
        $unknownFormats = array_values(array_diff($formats, self::KNOWN_EXPORT_FORMATS));
        if ($formats === [] || $unknownFormats !== []) {
            throw new ConfigValidationException('Exportformate dürfen nur md, csv, json, html, apps-csv oder apps-pdf enthalten.');
        }
        sort($formats, SORT_NATURAL | SORT_FLAG_CASE);

        $retention = $payload['retention'] ?? 50;
        if (!(is_int($retention) || (is_string($retention) && preg_match('/^\d+$/D', $retention) === 1))) {
            throw new ConfigValidationException('Retention muss eine ganze Zahl zwischen 1 und 500 sein.');
        }
        $retention = (int)$retention;
        if ($retention < 1 || $retention > 500) {
            throw new ConfigValidationException('Retention muss zwischen 1 und 500 liegen.');
        }

        $exportMetadataRetentionDays = $this->validateRetentionDays(
            $payload['export_metadata_retention_days'] ?? self::DEFAULT_RETENTION_DAYS,
            'Aufbewahrungsfrist für Exportmetadaten',
        );
        $auditRetentionDays = $this->validateRetentionDays(
            $payload['audit_retention_days'] ?? self::DEFAULT_RETENTION_DAYS,
            'Aufbewahrungsfrist für Auditprotokolle',
        );

        return [
            'scan_interval' => $interval,
            'strict_mode' => $this->toBool($payload['strict_mode'] ?? true),
            'include_users' => $this->toBool($payload['include_users'] ?? false),
            'redact_paths' => $this->toBool($payload['redact_paths'] ?? true),
            'include_share_metadata' => $this->toBool($payload['include_share_metadata'] ?? false),
            'export_formats' => $formats,
            'retention' => $retention,
            'export_metadata_retention_days' => $exportMetadataRetentionDays,
            'audit_retention_days' => $auditRetentionDays,
        ];
    }

    private function validateRetentionDays(mixed $value, string $label): int {
        if (!(is_int($value) || (is_string($value) && preg_match('/^\d+$/D', $value) === 1))) {
            throw new ConfigValidationException($label . ' muss eine ganze Zahl zwischen 1 und ' . self::MAX_RETENTION_DAYS . ' Tagen sein.');
        }
        $days = (int)$value;
        if ($days < 1 || $days > self::MAX_RETENTION_DAYS) {
            throw new ConfigValidationException($label . ' muss zwischen 1 und ' . self::MAX_RETENTION_DAYS . ' Tagen liegen.');
        }

        return $days;
    }

    private function toBool(mixed $value): bool {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }

        return (bool)$value;
    }
}
