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
    private const IMPLEMENTED_FORMATS = ['json', 'csv', 'md', 'html', 'apps-csv', 'apps-pdf'];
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
            'apps-csv' => $this->appsCsv($snapshot),
            'apps-pdf' => $this->appsPdf($snapshot),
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

    private function csv(Snapshot $snapshot): array
    {
        $handle = fopen('php://temp', 'w+');
        $organization = $this->organizationMetadata($snapshot);
        $header = [
            'Objekttyp',
            'App-ID',
            'Objekt/Funktion',
            'Berechtigungsart',
            'Bedingung',
            'Technische Quelle',
            'Aussagesicherheit',
            'Status',
            ...$snapshot->groups(),
            'Organisationsstatus',
            'Organisationsvertrag',
            'Organisationsdefinition',
            'Organisationsprüfsumme',
        ];
        // Backslashes stay literal; CSV quotes are escaped by doubling them.
        fputcsv($handle, array_map([$this, 'csvText'], $header), ',', '"', '');

        foreach ($snapshot->matrix() as $row)
        {
            $cells = [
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
            ];
            fputcsv($handle, array_map([$this, 'csvText'], $cells), ',', '"', '');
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

    /** Positivliste der aktivierten Apps als CSV. */
    private function appsCsv(Snapshot $snapshot): array
    {
        $handle = fopen('php://temp', 'w+');
        $header = ['App-ID', 'App', 'Version', 'Quelle', 'Gruppenbeschraenkt', 'Gruppen'];
        fputcsv($handle, array_map([$this, 'csvText'], $header), ',', '"', '');
        foreach ($snapshot->apps() as $app)
        {
            $cells = [
                (string)($app['app_id'] ?? ''),
                (string)($app['display_name'] ?? ''),
                (string)($app['version'] ?? ''),
                (string)($app['source'] ?? ''),
                !empty($app['restricted']) ? 'ja' : 'nein',
                implode(', ', array_map('strval', (array)($app['groups'] ?? []))) ?: 'global',
            ];
            fputcsv($handle, array_map([$this, 'csvText'], $cells), ',', '"', '');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return [
            'content' => $content === false ? '' : $content,
            'filename' => $snapshot->snapshotId() . '.apps.csv',
            'content_type' => 'text/csv; charset=utf-8',
        ];
    }

    /** Positivliste der aktivierten Apps als minimales, textbasiertes PDF (Core-Font Helvetica, Latin-1). */
    private function appsPdf(Snapshot $snapshot): array
    {
        $lines = ['Aktivierte Apps (' . $snapshot->snapshotId() . ')'];
        foreach ($snapshot->apps() as $app)
        {
            $lines[] = implode(' | ', [
                (string)($app['app_id'] ?? ''),
                (string)($app['display_name'] ?? ''),
                (string)($app['version'] ?? ''),
                (string)($app['source'] ?? ''),
                !empty($app['restricted']) ? 'gruppenbeschraenkt: ja' : 'gruppenbeschraenkt: nein',
                'Gruppen: ' . (implode(', ', array_map('strval', (array)($app['groups'] ?? []))) ?: 'global'),
            ]);
        }
        $content = $this->minimalPdf($lines);

        return [
            'content' => $content,
            'filename' => $snapshot->snapshotId() . '.apps.pdf',
            'content_type' => 'application/pdf',
        ];
    }

    /** Baut ein einseitiges PDF 1.4 mit einer Textzeile pro Element (WinAnsi/Latin-1). */
    private function minimalPdf(array $lines): string
    {
        $encoded = [];
        foreach ($lines as $line)
        {
            $text = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string)$line);
            $encoded[] = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text === false ? (string)$line : $text);
        }
        $streamLines = ['BT', '/F1 10 Tf', '14 780 Td', '16 TL'];
        foreach ($encoded as $text)
        {
            $streamLines[] = '(' . $text . ') Tj';
            $streamLines[] = 'T*';
        }
        $streamLines[] = 'ET';
        $stream = implode("\n", $streamLines) . "\n";

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Length ' . strlen($stream) . ' >>' . "\n" . 'stream' . "\n" . $stream . 'endstream';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body)
        {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= 'xref' . "\n" . '0 ' . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $num => $body)
        {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$num]) . "\n";
        }
        $pdf .= 'trailer' . "\n" . '<< /Size ' . (count($objects) + 1) . ' /Root 1 0 R >>' . "\n"
            . 'startxref' . "\n" . $xrefPos . "\n" . '%%EOF';

        return $pdf;
    }

    /** CSV quoting alone does not prevent spreadsheet formula interpretation. */
    private function csvText(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1
            ? "'" . $value
            : $value;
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
            ...$this->legendMarkdown(),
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
            $this->markdownMatrix($snapshot, $this->groupColumns($snapshot)),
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
        $style = '<style>'
            . 'table{border-collapse:collapse;margin-bottom:1em;}'
            . 'th,td{border:1px solid #ccc;padding:4px 8px;text-align:left;vertical-align:top;}'
            . 'thead th{background:#f4f4f4;}'
            . '.pm-cell-allow{color:#2e7d32;font-weight:700;}'
            . '.pm-cell-deny{color:#c62828;font-weight:700;}'
            . '</style>';
        $body = '<h1>' . $this->esc($title) . '</h1>'
            . '<p>Stand: ' . $this->esc($snapshot->createdAt()) . '<br>Scan-ID: ' . $this->esc($snapshot->snapshotId()) . '</p>'
            . '<p>' . $this->esc($this->organizationLabel($snapshot)) . '</p>'
            . '<h2>Compliance-Status</h2><p>' . $this->esc(strtoupper((string)($snapshot->summary()['compliance_status'] ?? 'UNKNOWN'))) . '</p>'
            . '<h2>Legende</h2><ul>' . implode('', array_map(
                fn(string $line): string => '<li><strong>' . $this->esc(explode(' – ', $line, 2)[0]) . '</strong> – ' . $this->esc(explode(' – ', $line, 2)[1] ?? '') . '</li>',
                $this->legendLines()
            )) . '</ul>'
            . '<h2>' . ($this->hasGroupFamilies($snapshot) ? 'Hauptmatrix (Gruppenfamilien)' : 'Hauptmatrix') . '</h2>'
            . $this->htmlMatrix($snapshot, $this->groupColumns($snapshot))
            . ($this->hasGroupFamilies($snapshot)
                ? '<h2>Enthaltene Rohgruppen</h2>' . $this->groupCatalogHtml($snapshot)
                    . '<h2>Rohmatrix</h2>' . $this->htmlTable($snapshot, $this->rawGroupColumns($snapshot))
                : '')
            . '<h2>Technische Hinweise</h2><p>Keine Dateiinhalte, Passwoerter, Tokens oder privaten Schluessel enthalten.</p>';

        return [
            'content' => '<!doctype html><meta charset="utf-8"><title>' . $this->esc($title) . '</title>' . $style . $body,
            'filename' => $snapshot->snapshotId() . '.html',
            'content_type' => 'text/html; charset=utf-8',
        ];
    }

    /**
     * Legendentexte der Zellzeichen — identisch zur Browser-Matrix (js/modules/render.js).
     */
    private function legendLines(): array {
        return [
            'X – Recht vorhanden (grün): Gruppenrecht oder Richtlinienwirkung „Erlaubt“',
            '✗ – explizite Richtlinienwirkung „Verweigert“ (rot)',
            '- – kein Recht',
            'k. A. – Zeile fachlich nicht auf Gruppen anwendbar (z. B. Datenschutzgrenze Dateiinhalte)',
            '? – technisch nicht eindeutig auslesbar',
            'UND – markierte Gruppenbedingungen müssen gemeinsam erfüllt sein',
            'R/W/C/D/S/A – Datei-Rechte: Lesen, Schreiben/Bearbeiten, Erstellen/Hochladen, Löschen, Teilen/Freigeben, Administrieren/Verwalten',
            'X (n/m) – bei Gruppenfamilien: nur n von m Gruppen haben dieses Recht (gilt auch für ✗)',
            'gemischt (x/y) – bei Gruppenfamilien: unterschiedliche Rechte über die Einzelgruppen (Details im Tooltip)',
        ];
    }

    private function legendMarkdown(): array {
        return array_map(static function (string $line): string {
            [$glyph, $text] = array_pad(explode(' – ', $line, 2), 2, '');
            return '- **' . $glyph . '** – ' . $text;
        }, $this->legendLines());
    }

    /**
     * Zell-Glyph wie in der Browser-Matrix (Spiegelung von cellGlyph() in js/modules/render.js):
     * Langwerte werden kompakt, n/a wird zu k. A., alle übrigen Werte (X, S, R, -, ?, UND,
     * Teilbelegungen, gemischt) bleiben stehen.
     */
    private function cellGlyph(string $value): string {
        if ($value === 'Erlaubt') {
            return 'X';
        }
        if ($value === 'Verweigert') {
            return '✗';
        }
        if (str_starts_with($value, 'Erlaubt (')) {
            return 'X (' . substr($value, strlen('Erlaubt ('));
        }
        if (str_starts_with($value, 'Verweigert (')) {
            return '✗ (' . substr($value, strlen('Verweigert ('));
        }
        if ($value === 'n/a') {
            return 'k. A.';
        }
        return $value;
    }

    private function cellGlyphClass(string $glyph): string {
        if ($glyph === 'X' || str_starts_with($glyph, 'X (')) {
            return 'pm-cell pm-cell-allow';
        }
        if ($glyph === '✗' || str_starts_with($glyph, '✗ (')) {
            return 'pm-cell pm-cell-deny';
        }
        return 'pm-cell';
    }

    private function appSource(Snapshot $snapshot, string $appId): string {
        foreach ($snapshot->apps() as $app) {
            if ((string)($app['app_id'] ?? '') === $appId) {
                return (string)($app['source'] ?? '');
            }
        }
        return '';
    }

    /**
     * Spiegelung von adapterCoverage() in js/modules/render.js.
     */
    private function adapterCoverage(Snapshot $snapshot, string $appId): string {
        $statuses = [];
        foreach ($snapshot->adapterStatus() as $entry) {
            if ((string)($entry['app_id'] ?? '') === $appId && (string)($entry['status'] ?? '') !== 'AVAILABILITY_ONLY') {
                $statuses[] = (string)($entry['status'] ?? 'UNKNOWN');
            }
        }
        if (in_array('IMPLEMENTED', $statuses, true) || in_array('SUPPORTED', $statuses, true)) {
            return 'IMPLEMENTED';
        }
        if (in_array('PARTIAL', $statuses, true)) {
            return 'PARTIAL';
        }
        if (in_array('UNSUPPORTED', $statuses, true)) {
            return 'UNSUPPORTED';
        }
        return 'UNKNOWN';
    }

    /**
     * Spiegelung von isNextcloudDefaultCoverage() in js/modules/render.js.
     */
    private function isNextcloudDefaultCoverage(Snapshot $snapshot, string $appId): bool {
        $coverage = $this->adapterCoverage($snapshot, $appId);
        return in_array($coverage, ['UNSUPPORTED', 'UNKNOWN'], true) && $this->appSource($snapshot, $appId) === 'shipped';
    }

    private function coverageLabel(Snapshot $snapshot, string $appId): string {
        if ($this->isNextcloudDefaultCoverage($snapshot, $appId)) {
            return 'Nextcloud-Default';
        }
        return match ($this->adapterCoverage($snapshot, $appId)) {
            'IMPLEMENTED' => 'Vollständig',
            'PARTIAL' => 'Teilweise',
            'UNSUPPORTED' => 'Kein Detailadapter',
            default => 'Unklar',
        };
    }

    private function permissionCountLabel(int $count): string {
        return $count === 1 ? '1 Berechtigung' : $count . ' Berechtigungen';
    }

    /**
     * App-Abschnitte wie in der Browser-Matrix (Spiegelung von matrixSections() in
     * js/modules/render.js): Sortierung nach App-ID, App-Nutzung innerhalb der App zuerst,
     * Anzeigename bevorzugt aus dem Snapshot-Inventar.
     *
     * @return array<int, array{appId: string, label: string, coverage: string, suppressDetail: bool, rows: MatrixRow[]}>
     */
    private function matrixSections(Snapshot $snapshot): array {
        $labels = [];
        foreach ($snapshot->apps() as $app) {
            $labels[(string)($app['app_id'] ?? '')] = (string)($app['display_name'] ?? $app['app_id'] ?? '');
        }
        $rows = $snapshot->matrix();
        usort($rows, static function (MatrixRow $a, MatrixRow $b): int {
            $cmp = strnatcasecmp($a->appId(), $b->appId());
            if ($cmp !== 0) {
                return $cmp;
            }
            $usageA = ($a->objectType() === 'App' || $a->detail() === 'App-Nutzung') ? 0 : 1;
            $usageB = ($b->objectType() === 'App' || $b->detail() === 'App-Nutzung') ? 0 : 1;
            if ($usageA !== $usageB) {
                return $usageA - $usageB;
            }
            return strnatcasecmp($a->objectType() . ' ' . $a->objectName(), $b->objectType() . ' ' . $b->objectName());
        });
        $sections = [];
        foreach ($rows as $row) {
            $appId = $row->appId();
            $last = $sections === [] ? null : $sections[count($sections) - 1];
            if ($last === null || $last['appId'] !== $appId) {
                $sections[] = [
                    'appId' => $appId,
                    'label' => $labels[$appId] ?? $appId,
                    'coverage' => $this->coverageLabel($snapshot, $appId),
                    'suppressDetail' => $this->isNextcloudDefaultCoverage($snapshot, $appId),
                    'rows' => [],
                ];
            }
            $sections[count($sections) - 1]['rows'][] = $row;
        }
        return $sections;
    }

    private function rowLabel(array $section, MatrixRow $row): string {
        // Wie im UI: bei Nextcloud-Default-Zeilen bleibt der Objektname als Zeilenanker.
        if ($section['suppressDetail']) {
            return $row->objectName();
        }
        return $row->detail() !== '' ? $row->detail() : '-';
    }

    /**
     * Hauptmatrix im Markdown wie die Browser-Matrix: ein Abschnitt pro App mit
     * Abdeckungs-Badge und Berechtigungsanzahl, darunter die Tabelle
     * Berechtigung | BR-Freigabe | Gruppenspalten mit den UI-Glyphen.
     */
    private function markdownMatrix(Snapshot $snapshot, array $columns): string {
        $out = [];
        foreach ($this->matrixSections($snapshot) as $section) {
            $out[] = '### ' . $section['label'] . ' · ' . $section['coverage'] . ' · ' . $this->permissionCountLabel(count($section['rows']));
            $out[] = '';
            $header = ['Berechtigung', 'BR-Freigabe', ...array_column($columns, 'label')];
            $out[] = '| ' . implode(' | ', array_map([$this, 'mdCell'], $header)) . ' |';
            $out[] = '| ' . implode(' | ', array_fill(0, count($header), '---')) . ' |';
            foreach ($section['rows'] as $row) {
                $cells = array_map(
                    fn(array $column): string => $this->cellGlyph($this->aggregateCell($row->cells(), $column)['value']),
                    $columns
                );
                $out[] = '| ' . implode(' | ', array_map([$this, 'mdCell'], [$this->rowLabel($section, $row), $row->status(), ...$cells])) . ' |';
            }
            $out[] = '';
        }
        return implode("\n", $out);
    }

    /**
     * Hauptmatrix im HTML wie die Browser-Matrix (App-Abschnitte, Berechtigung |
     * BR-Freigabe | Gruppenspalten, Glyphen mit farbigen Klassen und Rohwerten im title).
     */
    private function htmlMatrix(Snapshot $snapshot, array $columns): string {
        $html = '';
        foreach ($this->matrixSections($snapshot) as $section) {
            $html .= '<h3>' . $this->esc($section['label']) . ' · ' . $this->esc($section['coverage']) . ' · '
                . $this->esc($this->permissionCountLabel(count($section['rows']))) . '</h3>';
            $html .= '<table><thead><tr><th scope="col">Berechtigung</th><th scope="col">BR-Freigabe</th>';
            foreach ($columns as $column) {
                $html .= '<th scope="col">' . $this->esc($column['label']) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($section['rows'] as $row) {
                $html .= '<tr><th scope="row">' . $this->esc($this->rowLabel($section, $row)) . '</th>'
                    . '<td>' . $this->esc($row->status()) . '</td>';
                foreach ($columns as $column) {
                    $cell = $this->aggregateCell($row->cells(), $column);
                    $glyph = $this->cellGlyph($cell['value']);
                    $html .= '<td class="' . $this->cellGlyphClass($glyph) . '" title="' . $this->esc($cell['detail']) . '">' . $this->esc($glyph) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        }
        return $html;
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
     * - Die Bedingungs-Spalte zeigt das Residuum: durch Zellen gedeckte Gruppen- und
     *   nextcloud-admin-Bedingungen werden nicht wiederholt (conditionTextResidual).
     */
    private function accessRuleText(MatrixRow $row): string {
        return implode('; ', array_map(
            static fn($rule): string => $rule->conditionTextResidual(),
            $row->accessRules()
        ));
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

    /**
     * Vertrag (Simon 2026-12-29):
     * - Team-/Büro-Familien werden in der Familienansicht zu EINER aggregierten
     *   Spalte verdichtet (Label der Familie, alle Mitgliedergruppen); die
     *   einzelnen Teams/Büros sind in dieser Ansicht keine eigenen Spalten.
     * - Bereichsgruppen (semantic_type=area) erhalten keine eigene Spalte;
     *   Rollen- und sonstige Gruppen bleiben Spalten.
     */
    private function groupColumns(Snapshot $snapshot): array {
        if ($snapshot->groupCatalog() === []) {
            return $this->rawGroupColumns($snapshot);
        }

        $columns = [];
        foreach ($snapshot->groupCatalog() as $entry) {
            if (($entry['type'] ?? '') === 'family') {
                $groups = array_values(array_map('strval', is_array($entry['groups'] ?? null) ? $entry['groups'] : []));
                $columns[] = ['label' => (string)($entry['label'] ?? $entry['key'] ?? 'Familie'), 'groups' => $groups];
                continue;
            }
            if (($entry['semantic_type'] ?? '') === 'area') {
                continue;
            }
            $groups = array_values(array_map('strval', is_array($entry['groups'] ?? null) ? $entry['groups'] : []));
            $columns[] = ['label' => (string)($entry['label'] ?? $entry['key'] ?? 'Gruppe'), 'groups' => $groups];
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
