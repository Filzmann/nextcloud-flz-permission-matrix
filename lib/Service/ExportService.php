<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use InvalidArgumentException;
use OCA\FlzPermissionMatrix\Exception\ExportFormatNotAllowedException;
use OCA\FlzPermissionMatrix\Model\MatrixRow;
use OCA\FlzPermissionMatrix\Model\Snapshot;

/**
 * Zweck: Erzeugt freigegebene, datensparsame Snapshot-Exporte ohne den fachlichen Stand zu veraendern.
 *
 * Zusammenspiel:
 * - ConfigService erzwingt die Format-Allowlist; API und CLI liefern bzw. speichern das Ergebnis.
 * - Menschenlesbare Exporte zeigen zuerst Gruppenfamilien und danach die vollstaendige Rohmatrix.
 */
class ExportService {
    private const IMPLEMENTED_FORMATS = ['json', 'csv', 'md', 'html'];
    private const PATH_OBJECT_TYPES = ['SharedFolder', 'SharedFile', 'ExternalPath', 'TeamFolderPath'];

    public function __construct(
        private ConfigService $config
    ) {
    }

    public function allowedFormats(): array {
        return $this->config->exportFormats();
    }

    public function export(Snapshot $snapshot, string $format): array {
        $format = strtolower($format);
        $format = $format === 'markdown' ? 'md' : $format;
        if (!in_array($format, self::IMPLEMENTED_FORMATS, true)) {
            throw new InvalidArgumentException('Exportformat nicht unterstuetzt.');
        }
        if (!in_array($format, $this->allowedFormats(), true)) {
            throw new ExportFormatNotAllowedException('Exportformat ist nicht freigegeben.');
        }

        return match ($format) {
            'json' => $this->json($snapshot),
            'csv' => $this->csv($snapshot),
            'md' => $this->markdown($snapshot),
            'html' => $this->html($snapshot),
        };
    }

    private function json(Snapshot $snapshot): array {
        $payload = $snapshot->toArray();
        if ($this->config->redactPaths()) {
            $aliases = $this->pathAliases($snapshot);
            $rowKeys = [];
            foreach ($payload['matrix'] as &$row) {
                $identity = $this->pathIdentityFromArray($row);
                if ($identity === null || !isset($aliases[$identity])) {
                    continue;
                }
                $oldKey = (string)($row['row_key'] ?? '');
                $row['object'] = $aliases[$identity];
                $row['row_key'] = hash('sha256', implode('|', [
                    (string)($row['object_type'] ?? ''),
                    (string)($row['app_id'] ?? ''),
                    (string)$row['object'],
                    (string)($row['detail'] ?? ''),
                    (string)($row['permission_type'] ?? ''),
                ]));
                if ($oldKey !== '') {
                    $rowKeys[$oldKey] = $row['row_key'];
                }
            }
            unset($row);
            foreach ($payload['diff_to_baseline'] as &$diff) {
                $identity = $this->pathIdentityFromArray($diff);
                if ($identity !== null && isset($aliases[$identity])) {
                    $original = (string)($diff['object'] ?? '');
                    $diff['object'] = $aliases[$identity];
                    $diff['message'] = str_replace($original, $aliases[$identity], (string)($diff['message'] ?? ''));
                    $diff['row_key'] = hash('sha256', implode('|', [
                        (string)($diff['object_type'] ?? ''),
                        (string)($diff['app_id'] ?? ''),
                        (string)$diff['object'],
                        (string)($diff['group'] ?? ''),
                        (string)($diff['type'] ?? ''),
                    ]));
                }
                $diff['message'] = $this->redactText($snapshot, (string)($diff['message'] ?? ''));
                $oldKey = (string)($diff['row_key'] ?? '');
                if (isset($rowKeys[$oldKey])) {
                    $diff['row_key'] = $rowKeys[$oldKey];
                }
            }
            unset($diff);
        }

        return [
            'content' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'filename' => $snapshot->snapshotId() . '.json',
            'content_type' => 'application/json',
        ];
    }

    private function csv(Snapshot $snapshot): array {
        $handle = fopen('php://temp', 'w+');
        $organization = $this->organizationMetadata($snapshot);
        $header = [
            'Objekttyp', 'App-ID', 'Objekt/Funktion', 'Berechtigungsart', 'Bedingung',
            'Technische Quelle', 'Aussagesicherheit', 'Status', ...$snapshot->groups(),
            'Organisationsstatus', 'Organisationsvertrag', 'Organisationsdefinition', 'Organisationsprüfsumme',
        ];
        fputcsv($handle, array_map([$this, 'csvCell'], $header));

        foreach ($snapshot->matrix() as $row) {
            fputcsv($handle, array_map([$this, 'csvCell'], [
                $row->objectType(),
                $row->appId(),
                $this->exportObjectName($snapshot, $row),
                $row->permissionType(),
                $this->accessRuleText($row),
                $this->accessRuleSources($row),
                $this->accessRuleConfidence($row),
                $row->status(),
                ...array_map(fn(string $group): string => (string)($row->cells()[$group] ?? '-'), $snapshot->groups()),
                $organization['status'],
                $organization['contract_version'],
                $organization['definition_version'],
                $organization['checksum'],
            ]));
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return [
            'content' => $content === false ? '' : $content,
            'filename' => $snapshot->snapshotId() . '.csv',
            'content_type' => 'text/csv; charset=utf-8',
        ];
    }

    /** Neutralisiert CSV-Formel-Injection: führendes =, +, -, @, Tab oder CR wird als Text markiert. */
    private function csvCell(mixed $value): string {
        $value = (string)$value;
        if ($value !== '' && strpbrk($value[0], "=+@-\t\r") !== false) {
            return "'" . $value;
        }
        return $value;
    }

    private function markdown(Snapshot $snapshot): array {
        $summary = $snapshot->summary();
        $lines = [
            '# Berechtigungsmatrix Nextcloud',
            '',
            'Stand: ' . $snapshot->createdAt(),
            'Instanz: Nextcloud',
            'Nextcloud-Version: ' . $snapshot->nextcloudVersion(),
            'Erstellt durch: flz_permission_matrix',
            'Baseline: ' . (string)($summary['baseline_snapshot'] ?? 'nicht gesetzt'),
            'Scan-ID: ' . $snapshot->snapshotId(),
            $this->organizationLabel($snapshot),
            '',
            '## Zweck',
            '',
            'Diese Matrix dokumentiert den gruppenbezogenen Berechtigungsstand der Nextcloud-Instanz. Sie dient als Positivliste. Berechtigungen, die nicht aufgefuehrt oder als nicht freigegeben markiert sind, gelten nicht als durch diese Matrix freigegeben.',
            '',
            '## Legende',
            '',
            'X = Gruppenrecht vorhanden (Kreuz); - = kein Gruppenrecht (kein Kreuz); AND = markierte Gruppenbedingungen müssen gemeinsam erfüllt sein; allow = erlaubt, deny = verweigert (explizite Richtlinienwirkung); R = Lesen; W = Schreiben / Bearbeiten; C = Erstellen / Hochladen; D = Löschen; S = Teilen / Freigeben; A = Administrieren / Verwalten; n/a (k. A.) = Zeile fachlich nicht auf Gruppen anwendbar, z. B. Datenschutzgrenze Dateiinhalte; ? = technisch nicht eindeutig auslesbar; UNSUPPORTED = App oder Berechtigungsmodell noch nicht unterstützt; NOT_APPROVED = nicht in der Positivliste freigegeben.',
            '',
            '## Zusammenfassung',
            '',
            '- Gruppen: ' . (string)($summary['group_count'] ?? count($snapshot->groups())),
            '- Aktivierte Apps: ' . (string)($summary['app_count'] ?? count($snapshot->apps())),
            '- Gruppenbeschraenkte Apps: ' . (string)($summary['restricted_app_count'] ?? 0),
            '- Berechtigungsobjekte: ' . (string)($summary['object_count'] ?? count($snapshot->matrix())),
            '- Warnungen: ' . (string)($summary['warning_count'] ?? count($snapshot->warnings())),
            '- Nicht unterstuetzte Apps: ' . (string)($summary['unsupported_count'] ?? count($snapshot->unsupportedApps())),
            '',
            '## Compliance-Status',
            '',
            strtoupper((string)($summary['compliance_status'] ?? 'UNKNOWN')),
            '',
            $this->hasGroupFamilies($snapshot) ? '## Hauptmatrix (Gruppenfamilien)' : '## Hauptmatrix',
            '',
            $this->markdownTable($snapshot, $this->groupColumns($snapshot)),
            ...($this->hasGroupFamilies($snapshot) ? [
                '',
                '## Enthaltene Rohgruppen',
                '',
                $this->groupCatalogMarkdown($snapshot),
                '',
                '## Rohmatrix',
                '',
                $this->markdownTable($snapshot, $this->rawGroupColumns($snapshot)),
            ] : []),
            '',
            '## App-spezifische Detailtabellen',
            '',
            $this->appDetailsMarkdown($snapshot),
            '',
            '## Aenderungen gegenueber Baseline',
            '',
            $this->diffMarkdown($snapshot, $snapshot->diffToBaseline()),
            '',
            '## Nicht unterstuetzte oder nicht eindeutig auslesbare Bereiche',
            '',
            $this->warningsMarkdown($snapshot),
            '',
            '## Pruefhinweise fuer IKT-Ausschuss und Betriebsrat',
            '',
            '- Bereiche mit `?`, `UNKNOWN`, `UNSUPPORTED` oder `NOT_APPROVED` fachlich klaeren.',
            '- Neue oder erweiterte Rechte erst nach bewusster Freigabe in die Baseline uebernehmen.',
            '',
            '## Technische Hinweise',
            '',
            'Keine Dateiinhalte, Passwoerter, Tokens oder privaten Schluessel enthalten.',
        ];

        return [
            'content' => implode("\n", $lines) . "\n",
            'filename' => $snapshot->snapshotId() . '.md',
            'content_type' => 'text/markdown; charset=utf-8',
        ];
    }

    private function html(Snapshot $snapshot): array {
        $title = 'Berechtigungsmatrix Nextcloud';
        $body = '<h1>' . $this->esc($title) . '</h1>'
            . '<p>Stand: ' . $this->esc($snapshot->createdAt()) . '<br>Scan-ID: ' . $this->esc($snapshot->snapshotId()) . '</p>'
            . '<p>' . $this->esc($this->organizationLabel($snapshot)) . '</p>'
            . '<h2>Compliance-Status</h2><p>' . $this->esc(strtoupper((string)($snapshot->summary()['compliance_status'] ?? 'UNKNOWN'))) . '</p>'
            . '<h2>' . ($this->hasGroupFamilies($snapshot) ? 'Hauptmatrix (Gruppenfamilien)' : 'Hauptmatrix') . '</h2>'
            . $this->htmlTable($snapshot, $this->groupColumns($snapshot))
            . ($this->hasGroupFamilies($snapshot)
                ? '<h2>Enthaltene Rohgruppen</h2>' . $this->groupCatalogHtml($snapshot)
                    . '<h2>Rohmatrix</h2>' . $this->htmlTable($snapshot, $this->rawGroupColumns($snapshot))
                : '')
            . '<h2>Technische Hinweise</h2><p>Keine Dateiinhalte, Passwoerter, Tokens oder privaten Schluessel enthalten.</p>';

        return [
            'content' => '<!doctype html><meta charset="utf-8"><title>' . $this->esc($title) . '</title>' . $body,
            'filename' => $snapshot->snapshotId() . '.html',
            'content_type' => 'text/html; charset=utf-8',
        ];
    }

    private function markdownTable(Snapshot $snapshot, array $columns): string {
        $header = ['Objekttyp', 'App-ID', 'Objekt/Funktion', 'Berechtigungsart', 'Bedingung', 'Technische Quelle', 'Aussagesicherheit', 'Status', ...array_column($columns, 'label')];
        $lines = [
            '| ' . implode(' | ', array_map([$this, 'mdCell'], $header)) . ' |',
            '| ' . implode(' | ', array_fill(0, count($header), '---')) . ' |',
        ];

        foreach ($snapshot->matrix() as $row) {
            $lines[] = '| ' . implode(' | ', array_map([$this, 'mdCell'], [
                $row->objectType(),
                $row->appId(),
                $this->exportObjectName($snapshot, $row),
                $row->permissionType(),
                $this->accessRuleText($row),
                $this->accessRuleSources($row),
                $this->accessRuleConfidence($row),
                $row->status(),
                ...array_map(fn(array $column): string => $this->aggregateCell($row->cells(), $column)['value'], $columns),
            ])) . ' |';
        }

        return implode("\n", $lines);
    }

    private function appDetailsMarkdown(Snapshot $snapshot): string {
        $lines = [];
        foreach ($snapshot->apps() as $app) {
            $groups = $app['groups'] === [] ? 'global' : implode(', ', $app['groups']);
            $lines[] = '- ' . $app['app_id'] . ' (' . $app['display_name'] . '), Version ' . $app['version'] . ', Quelle ' . $app['source'] . ', Gruppen: ' . $groups;
        }

        return $lines === [] ? 'Keine Apps erkannt.' : implode("\n", $lines);
    }

    private function diffMarkdown(Snapshot $snapshot, array $diffs): string {
        if ($diffs === []) {
            return 'Keine Abweichungen.';
        }

        return implode("\n", array_map(function(array $diff) use ($snapshot): string {
            return '- [' . ($diff['severity'] ?? 'info') . '] ' . ($diff['type'] ?? 'PERMISSION_CHANGED') . ': '
                . $this->redactText($snapshot, (string)($diff['message'] ?? ''));
        }, $diffs));
    }

    private function warningsMarkdown(Snapshot $snapshot): string {
        $items = array_values(array_unique([...$snapshot->warnings(), ...array_map(static fn(string $app): string => 'Nicht unterstuetzt: ' . $app, $snapshot->unsupportedApps())]));
        if ($items === []) {
            return 'Keine.';
        }

        return implode("\n", array_map(static fn(string $warning): string => '- ' . $warning, $items));
    }

    private function htmlTable(Snapshot $snapshot, array $columns): string {
        $header = ['Objekttyp', 'App-ID', 'Objekt/Funktion', 'Berechtigungsart', 'Bedingung', 'Technische Quelle', 'Aussagesicherheit', 'Status', ...array_column($columns, 'label')];
        $html = '<table><thead><tr>';
        foreach ($header as $cell) {
            $html .= '<th scope="col">' . $this->esc($cell) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($snapshot->matrix() as $row) {
            $html .= '<tr><th scope="row">' . $this->esc($row->objectType()) . '</th>';
            foreach ([
                $row->appId(),
                $this->exportObjectName($snapshot, $row),
                $row->permissionType(),
                $this->accessRuleText($row),
                $this->accessRuleSources($row),
                $this->accessRuleConfidence($row),
                $row->status(),
            ] as $cell) {
                $html .= '<td>' . $this->esc($cell) . '</td>';
            }
            foreach ($columns as $column) {
                $cell = $this->aggregateCell($row->cells(), $column);
                $html .= '<td title="' . $this->esc($cell['detail']) . '">' . $this->esc($cell['value']) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * Zweck: Macht verschachtelte Gruppenbedingungen in menschenlesbaren Exporten pruefbar.
     *
     * Vertrag:
     * - Mehrere Regeln einer Zeile bleiben einzeln erkennbar; Zeilen ohne AccessRule bleiben leer.
     */
    private function accessRuleText(MatrixRow $row): string {
        // Residuum ohne die durch Zellen gedeckten Anteile (Gruppen, nextcloud-admin):
        // X/UND stehen in den Gruppenspalten, das Admin-X in der admin-Spalte.
        $texts = [];
        foreach ($row->accessRules() as $rule) {
            $residual = $rule->conditionTextResidual();
            if ($residual !== '') {
                $texts[] = $residual;
            }
        }
        return implode('; ', $texts);
    }

    private function accessRuleSources(MatrixRow $row): string {
        $sources = array_map(
            static fn($rule): string => $rule->source(),
            $row->accessRules()
        );

        return implode('; ', array_values(array_unique($sources === [] ? [$row->source()] : $sources)));
    }

    private function accessRuleConfidence(MatrixRow $row): string {
        $confidence = array_map(
            static fn($rule): string => $rule->confidence(),
            $row->accessRules()
        );

        return implode('; ', array_values(array_unique($confidence === [] ? [$row->confidence()] : $confidence)));
    }

    private function hasGroupFamilies(Snapshot $snapshot): bool {
        foreach ($snapshot->groupCatalog() as $entry) {
            if (($entry['type'] ?? '') === 'family') {
                return true;
            }
        }

        return false;
    }

    private function groupColumns(Snapshot $snapshot): array {
        if ($snapshot->groupCatalog() === []) {
            return $this->rawGroupColumns($snapshot);
        }

        // Spiegelung zu JS groupColumns(): Kombinierte Familien mit gemischten
        // Rollen haben bereichsgestaffelte Rechte (nur sich / eigener Bereich /
        // fremder Bereich / alles). Diese Staffelung gilt pro Bereich, nicht pro
        // Familie — solche Familien bekommen keine eigene aggregierte Spalte,
        // sondern ihre Einzelgruppen bleiben als Spalten sichtbar.
        $columns = [];
        foreach ($snapshot->groupCatalog() as $entry) {
            // Spiegelung zu JS groupColumns(): Bereichsgruppen (semantic_type area)
            // haben keine eigenen Spalten; Rollengruppen (role) schon.
            if ((string)($entry['semantic_type'] ?? '') === 'area') {
                continue;
            }
            $groups = array_values(array_map('strval', is_array($entry['groups'] ?? null) ? $entry['groups'] : []));
            $isFamily = ($entry['type'] ?? '') === 'family';
            $members = is_array($entry['members'] ?? null) ? $entry['members'] : [];
            // Team-Familien (Assistenznehmer-Teams) werden nicht aggregiert:
            // Berechtigungen sind teambezogen (Kollegen des Teams sehen, Plaene
            // des Teams bearbeiten/loeschen), daher bleiben die Einzelgruppen Spalten.
            if ($isFamily) {
                $memberLabels = [];
                foreach ($members as $member) {
                    $memberLabels[(string)($member['group'] ?? '')] = (string)($member['label'] ?? $member['group'] ?? '');
                }
                foreach ($groups as $group) {
                    $columns[] = ['label' => $memberLabels[$group] ?? $group, 'groups' => [$group]];
                }
                continue;
            }

            $label = (string)($entry['label'] ?? $entry['key'] ?? 'Gruppe');
            if ($isFamily) {
                $count = count($groups);
                $label .= ' (' . $count . ' ' . ($count === 1 ? 'Gruppe' : 'Gruppen') . ')';
            }

            $columns[] = ['label' => $label, 'groups' => $groups];
        }

        return $columns;
    }

    private function rawGroupColumns(Snapshot $snapshot): array {
        return array_map(
            static fn(string $group): array => ['label' => $group, 'groups' => [$group]],
            $snapshot->groups()
        );
    }

    /**
     * Zweck: Verdichtet Rohzellen einer Familie, ohne Teilbelegungen oder Konflikte zu verbergen.
     *
     * Spiegelung:
     * - JS: PermissionMatrix.render.aggregateCell() bildet dieselben Werte fuer die Browsermatrix.
     *
     * Vertrag:
     * - Einheitliche Werte bleiben unveraendert; Teilbelegungen tragen n/m, unterschiedliche
     *   relevante Werte werden als gemischt markiert. detail behaelt alle Rohwerte.
     *
     * @return array{value: string, detail: string}
     */
    private function aggregateCell(array $cells, array $column): array {
        $groups = $column['groups'];
        $values = array_map(static fn(string $group): string => (string)($cells[$group] ?? '-'), $groups);
        $unique = array_values(array_unique($values));
        $details = [];
        foreach ($groups as $index => $group) {
            $details[] = $group . ': ' . $values[$index];
        }
        $detail = implode('; ', $details);
        if (count($unique) === 1) {
            return ['value' => $unique[0], 'detail' => $detail];
        }

        $relevant = array_values(array_filter($values, static fn(string $value): bool => !in_array($value, ['-', 'n/a'], true)));
        if ($relevant === []) {
            return ['value' => '-', 'detail' => $detail];
        }
        $relevantUnique = array_values(array_unique($relevant));
        if (count($relevantUnique) === 1) {
            return [
                'value' => $relevantUnique[0] . ' (' . count($relevant) . '/' . count($values) . ')',
                'detail' => $detail,
            ];
        }

        return ['value' => 'gemischt (' . count($relevant) . '/' . count($values) . ')', 'detail' => $detail];
    }

    private function groupCatalogMarkdown(Snapshot $snapshot): string {
        $lines = [];
        foreach ($snapshot->groupCatalog() as $entry) {
            if (($entry['type'] ?? '') !== 'family') {
                continue;
            }
            $groups = is_array($entry['groups'] ?? null) ? $entry['groups'] : [];
            $lines[] = '- **' . $this->mdCell((string)($entry['label'] ?? $entry['key'] ?? 'Gruppenfamilie'))
                . ':** ' . implode(', ', array_map(fn($group): string => $this->mdCell((string)$group), $groups));
        }

        return implode("\n", $lines);
    }

    private function groupCatalogHtml(Snapshot $snapshot): string {
        $html = '<ul>';
        foreach ($snapshot->groupCatalog() as $entry) {
            if (($entry['type'] ?? '') !== 'family') {
                continue;
            }
            $groups = is_array($entry['groups'] ?? null) ? $entry['groups'] : [];
            $html .= '<li><strong>' . $this->esc((string)($entry['label'] ?? $entry['key'] ?? 'Gruppenfamilie'))
                . ':</strong> ' . $this->esc(implode(', ', array_map('strval', $groups))) . '</li>';
        }

        return $html . '</ul>';
    }

    /**
     * Zweck: Redigiert konkrete Datei-/Ordnerziele ohne sie durch reproduzierbare Pfad-Hashes zu ersetzen.
     *
     * Vertrag:
     * - Gleiche Ziele erhalten innerhalb genau eines Exports denselben neutralen Platzhalter.
     * - Der Platzhalter erlaubt keine Woerterbuchsuche nach dem Originalpfad.
     */
    private function exportObjectName(Snapshot $snapshot, MatrixRow $row): string {
        if (!$this->config->redactPaths()) {
            return $row->objectName();
        }
        $identity = $this->pathIdentity($row);
        if ($identity === null) {
            return $row->objectName();
        }

        return $this->pathAliases($snapshot)[$identity] ?? '[Pfad redigiert]';
    }

    /** @return array<string, string> */
    private function pathAliases(Snapshot $snapshot): array {
        $aliases = [];
        foreach ($snapshot->matrix() as $row) {
            $identity = $this->pathIdentity($row);
            if ($identity === null || isset($aliases[$identity])) {
                continue;
            }
            $aliases[$identity] = '[Pfad redigiert ' . (count($aliases) + 1) . ']';
        }
        foreach ($snapshot->diffToBaseline() as $diff) {
            if (!is_array($diff)) {
                continue;
            }
            $identity = $this->pathIdentityFromArray($diff);
            if ($identity === null || isset($aliases[$identity])) {
                continue;
            }
            $aliases[$identity] = '[Pfad redigiert ' . (count($aliases) + 1) . ']';
        }

        return $aliases;
    }

    private function pathIdentity(MatrixRow $row): ?string {
        if (!in_array($row->objectType(), self::PATH_OBJECT_TYPES, true)) {
            return null;
        }

        return implode("\0", [$row->objectType(), $row->appId(), $row->objectName()]);
    }

    private function pathIdentityFromArray(array $row): ?string {
        $objectType = (string)($row['object_type'] ?? '');
        if (!in_array($objectType, self::PATH_OBJECT_TYPES, true)) {
            return null;
        }

        return implode("\0", [$objectType, (string)($row['app_id'] ?? ''), (string)($row['object'] ?? '')]);
    }

    private function redactText(Snapshot $snapshot, string $text): string {
        if (!$this->config->redactPaths()) {
            return $text;
        }
        $replace = [];
        foreach ($snapshot->matrix() as $row) {
            $identity = $this->pathIdentity($row);
            if ($identity !== null && $row->objectName() !== '') {
                $replace[$row->objectName()] = $this->pathAliases($snapshot)[$identity] ?? '[Pfad redigiert]';
            }
        }
        foreach ($snapshot->diffToBaseline() as $diff) {
            if (!is_array($diff)) {
                continue;
            }
            $identity = $this->pathIdentityFromArray($diff);
            $object = (string)($diff['object'] ?? '');
            if ($identity !== null && $object !== '') {
                $replace[$object] = $this->pathAliases($snapshot)[$identity] ?? '[Pfad redigiert]';
            }
        }

        return strtr($text, $replace);
    }

    private function mdCell(string $value): string {
        return str_replace(["\n", '|'], [' ', '\\|'], $value);
    }

    private function organizationMetadata(Snapshot $snapshot): array {
        $organization = $snapshot->metadata()['organization_snapshot'] ?? [];

        return [
            'status' => (string)($organization['status'] ?? 'UNKNOWN'),
            'contract_version' => (string)($organization['contract_version'] ?? '0'),
            'definition_version' => (string)($organization['definition_version'] ?? '0'),
            'checksum' => (string)($organization['checksum'] ?? ''),
        ];
    }

    private function organizationLabel(Snapshot $snapshot): string {
        $organization = $this->organizationMetadata($snapshot);

        return 'Organisationsvertrag: ' . $organization['status']
            . ' · Vertrag ' . $organization['contract_version']
            . ' · Definition ' . $organization['definition_version']
            . ' · Prüfsumme ' . ($organization['checksum'] !== '' ? $organization['checksum'] : 'nicht verfügbar');
    }

    private function esc(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
