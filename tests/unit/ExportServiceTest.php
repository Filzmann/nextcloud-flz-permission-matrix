<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\Model\MatrixRow;
use OCA\FlzPermissionMatrix\Model\AccessCondition;
use OCA\FlzPermissionMatrix\Model\AccessRule;
use OCA\FlzPermissionMatrix\Model\Snapshot;
use OCA\FlzPermissionMatrix\Exception\ExportFormatNotAllowedException;
use OCA\FlzPermissionMatrix\Service\ConfigService;
use OCA\FlzPermissionMatrix\Service\ExportService;

class ExportTestConfig extends ConfigService {
    public function __construct(private array $formats, private bool $redact = true) {
    }

    public function exportFormats(): array {
        return $this->formats;
    }

    public function redactPaths(): bool {
        return $this->redact;
    }
}

$snapshot = new Snapshot(
    'pm-test',
    '2026-07-05T12:00:00+00:00',
    '34.0.0',
    ['Betriebsrat', 'IKT-Ausschuss', 'flz-ASN-Ada', 'flz-ASN-Berta', 'flz-EB-Ada', 'admin'],
    [['app_id' => 'files', 'display_name' => 'Dateien', 'version' => '1.0', 'source' => 'shipped', 'restricted' => false, 'groups' => []]],
    [
        new MatrixRow('App', 'files', 'Dateien', 'App-Nutzung', 'App-Verfuegbarkeit', 'APPROVED', 'core-app-config', 'high', [
            'Betriebsrat' => 'X',
            'IKT-Ausschuss' => 'X',
            'flz-ASN-Ada' => 'X',
            'flz-ASN-Berta' => '-',
            'flz-EB-Ada' => 'X',
        ], [], [new AccessRule(
            'app.use',
            'allow',
            'app:files',
            AccessCondition::all([
                AccessCondition::group('flz-ASN-Ada'),
                AccessCondition::group('flz-EB-Ada'),
            ]),
            'test:files-policy',
            'high'
        )]),
        new MatrixRow('Policy', 'core', 'Teilen', 'Dateioperation', 'Sharing', 'UNKNOWN', 'core-sharing', 'medium', [
            'Betriebsrat' => 'S',
            'IKT-Ausschuss' => 'S',
            'flz-ASN-Ada' => 'S',
            'flz-ASN-Berta' => '?',
            'flz-EB-Ada' => 'S',
        ]),
        new MatrixRow('Sprechstundenbuch', 'brsprechstundenbuch', 'Bearbeiter einladen', 'Weitere BR-Mitglieder einladen', 'Bearbeiter einladen', 'NEW', 'permission-provider:v1', 'high', [
            'Betriebsrat' => 'X',
            'IKT-Ausschuss' => '-',
            'flz-ASN-Ada' => '-',
            'flz-ASN-Berta' => '-',
            'flz-EB-Ada' => '-',
            'admin' => '-',
        ], [], [new AccessRule(
            'brsprechstundenbuch.invite',
            'allow',
            'app:brsprechstundenbuch',
            AccessCondition::all([
                AccessCondition::group('Betriebsrat'),
                AccessCondition::self(),
            ]),
            'brsprechstundenbuch:SprechstundenAccessService',
            'high'
        )]),
        new MatrixRow('Administration', 'brsprechstundenbuch', 'Bereichskonfiguration', 'Aktive Bereiche verwalten', 'Bereiche konfigurieren', 'NEW', 'permission-provider:v1', 'high', [
            'Betriebsrat' => '-',
            'IKT-Ausschuss' => '-',
            'flz-ASN-Ada' => '-',
            'flz-ASN-Berta' => '-',
            'flz-EB-Ada' => '-',
            'admin' => 'X',
        ], [], [new AccessRule(
            'brsprechstundenbuch.bereiche.manage',
            'allow',
            'app-settings',
            AccessCondition::nextcloudAdmin(),
            'brsprechstundenbuch:SprechstundenAccessService',
            'high'
        )]),
        new MatrixRow('SharedFolder', 'files_sharing', '/Personal/Akte', 'Gruppenfreigabe · Referenz test', 'Lesen', 'NEW', 'nextcloud:OCP\\Share\\IManager::getSharesBy', 'high', [
            'Betriebsrat' => 'R',
            'IKT-Ausschuss' => '-',
            'flz-ASN-Ada' => '-',
            'flz-ASN-Berta' => '-',
            'flz-EB-Ada' => '-',
        ]),
        new MatrixRow('Testobjekt', 'brsprechstundenbuch', 'Testobjekt', 'Freigabe-Test', 'Lesen', 'NEW', 'permission-provider:v1', 'high', [
            'Betriebsrat' => 'Erlaubt',
            'IKT-Ausschuss' => 'Verweigert',
            'flz-ASN-Ada' => '-',
            'flz-ASN-Berta' => '-',
            'flz-EB-Ada' => '-',
        ]),
    ],
    [],
    [],
    [[
        'type' => 'PERMISSION_REMOVED',
        'severity' => 'info',
        'row_key' => 'removed-path-key',
        'group' => null,
        'old' => 'present',
        'new' => 'removed',
        'object_type' => 'SharedFolder',
        'app_id' => 'files_sharing',
        'object' => '/Removed/Folder',
        'message' => 'SharedFolder files_sharing / /Removed/Folder: PERMISSION_REMOVED',
    ]],
    ['redacted' => true, 'organization_snapshot' => [
        'status' => 'VALID',
        'contract_version' => 1,
        'definition_version' => 4,
        'checksum' => str_repeat('a', 64),
    ]],
    ['compliance_status' => 'green', 'baseline_snapshot' => 'base'],
    [],
    [[
        'key' => 'family:flzplaner_assistance_teams',
        'label' => 'Assistenten',
        'type' => 'family',
        'source_app' => 'flzplaner',
        'family' => 'flzplaner_assistance_teams',
        'groups' => ['flz-ASN-Ada', 'flz-ASN-Berta'],
        'count' => 2,
    ], [
        'key' => 'family:flzplaner_eb_roles',
        'label' => 'Filzmann Assistenzplanung · Einsatzbegleitung',
        'type' => 'family',
        'source_app' => 'flzplaner',
        'family' => 'flzplaner_eb_roles',
        'groups' => ['flz-EB-Ada'],
        'count' => 1,
    ], [
        'key' => 'family:flzplaner_mixed',
        'label' => 'Team Gemischt',
        'type' => 'family',
        'source_app' => 'flzplaner',
        'family' => 'flzplaner_mixed',
        'groups' => ['flz-MIX-A', 'flz-MIX-B'],
        'count' => 2,
        'members' => [
            ['group' => 'flz-MIX-A', 'label' => 'Team Gemischt · Assistenz', 'team' => 'Gemischt', 'role' => 'assistant'],
            ['group' => 'flz-MIX-B', 'label' => 'Team Gemischt · Einsatzbegleitung', 'team' => 'Gemischt', 'role' => 'eb'],
        ],
    ], [
        'key' => 'Bereich Nordost', 'label' => 'Bereich · Nordost', 'type' => 'group',
        'source_app' => 'flz_organization', 'family' => null, 'groups' => ['Bereich Nordost'], 'count' => 1,
        'semantic_type' => 'area', 'semantic_key' => 'nordost',
    ], [
        'key' => 'Büroorganisation', 'label' => 'Rolle · Büroorganisation', 'type' => 'group',
        'source_app' => 'flz_organization', 'family' => null, 'groups' => ['Büroorganisation'], 'count' => 1,
        'semantic_type' => 'role', 'semantic_key' => 'buero_organisation',
    ], [
        'key' => 'Betriebsrat', 'label' => 'Betriebsrat', 'type' => 'group',
        'source_app' => null, 'family' => null, 'groups' => ['Betriebsrat'], 'count' => 1,
    ], [
        'key' => 'IKT-Ausschuss', 'label' => 'IKT-Ausschuss', 'type' => 'group',
        'source_app' => null, 'family' => null, 'groups' => ['IKT-Ausschuss'], 'count' => 1,
    ]]
);

$service = new ExportService(new ExportTestConfig(['md', 'csv', 'json', 'html']));
$json = $service->export($snapshot, 'json');
$csv = $service->export($snapshot, 'csv');
$md = $service->export($snapshot, 'md');
$html = $service->export($snapshot, 'html');

assertContainsText('"snapshot_id": "pm-test"', $json['content'], 'json export should contain snapshot id');
assertContainsText('"checksum": "' . str_repeat('a', 64) . '"', $json['content'], 'json should record the organization source checksum.');
assertContainsText('Objekttyp,App-ID', $csv['content'], 'csv export should contain header');
assertContainsText(str_repeat('a', 64), $csv['content'], 'csv should record the organization source checksum.');
assertContainsText('Bedingung,"Technische Quelle",Aussagesicherheit', $csv['content'], 'csv should expose the evidence columns separately from status.');
assertContainsText('App-Verfuegbarkeit,,test:files-policy,high', $csv['content'], 'reine Gruppen-UND-Bedingungen bleiben in der Bedingungs-Spalte leer; die Zellen tragen AND.');
assertSameValue(false, str_contains($csv['content'], 'Gruppe flz-ASN-Ada UND Gruppe flz-EB-Ada'), 'csv must not repeat group conditions that the cells already express.');
assertContainsText('"Bereiche konfigurieren",,brsprechstundenbuch:SprechstundenAccessService', $csv['content'], 'reines nextcloud-admin bleibt in der Bedingungs-Spalte leer; die admin-Spalte traegt das X');
assertSameValue(false, str_contains($csv['content'], 'Nextcloud-Administration'), 'csv must not repeat the hardcoded admin condition as text.');
assertSameValue(false, str_contains($html['content'], '<td>Nextcloud-Administration</td>'), 'html must not repeat the hardcoded admin condition as text.');
assertSameValue(false, str_contains($csv['content'], 'Eigene Person oder eigenes Objekt'), 'csv: UND aus Gruppe+self projiziert als X — kein Residuum, keine Doppelformulierung.');
assertSameValue(false, str_contains($csv['content'], 'Gruppe Betriebsrat UND Eigene Person'), 'csv must not repeat the group part of a mixed AND condition as text.');
assertContainsText('# Berechtigungsmatrix Nextcloud', $md['content'], 'markdown export should contain title');
assertContainsText('Organisationsvertrag: VALID · Vertrag 1 · Definition 4 · Prüfsumme ' . str_repeat('a', 64), $md['content'], 'markdown should identify its canonical organization source.');
assertContainsText('Keine Dateiinhalte', $md['content'], 'markdown export should contain security note');
// Legende wie in der Browser-Matrix (gleiche Zellzeichen wie die UI)
assertContainsText('**X** – Recht vorhanden (grün)', $md['content'], 'Legende erklaert das Erlaubt-Glyph wie im UI.');
assertContainsText('**✗** – explizite Richtlinienwirkung „Verweigert“ (rot)', $md['content'], 'Legende erklaert das Verweigert-Glyph wie im UI.');
assertContainsText('**-** – kein Recht', $md['content'], 'legend must explain the empty cell as a clear negative.');
assertContainsText('**k. A.** – Zeile fachlich nicht auf Gruppen anwendbar', $md['content'], 'legend must distinguish k. A. from a missing right.');
assertContainsText('**UND** – markierte Gruppenbedingungen müssen gemeinsam erfüllt sein', $md['content'], 'markdown should explain composite group cells.');
assertContainsText('**X (n/m)** – bei Gruppenfamilien: nur n von m Gruppen haben dieses Recht', $md['content'], 'Legende erklaert Teilbelegung bei Familien wie im UI.');
assertContainsText('**gemischt (x/y)** – bei Gruppenfamilien: unterschiedliche Rechte', $md['content'], 'Legende erklaert gemischte Familienzellen wie im UI.');
assertContainsText('Technische Quelle', $md['content'], 'markdown should expose the evidence source.');
assertSameValue(false, str_contains($md['content'], '(Gruppe flz-ASN-Ada UND Gruppe flz-EB-Ada)'), 'markdown must not repeat group conditions that the cells already express.');
assertSameValue(false, str_contains($md['content'], 'Eigene Person oder eigenes Objekt'), 'markdown: UND aus Gruppe+self projiziert als X — kein Residuum, keine Doppelformulierung.');
assertContainsText('## Hauptmatrix (Gruppenfamilien)', $md['content'], 'markdown should lead with the summarized group-family matrix.');
// Familienansicht: jede Gruppenfamilie (Teams wie EB-Rollen wie gemischte Kombinationen)
// ist GENAU EINE aggregierte Spalte in der Hauptmatrix; die Einzelgruppen sind dort
// keine eigenen Spalten (sie bleiben in der Rohmatrix und im Gruppenkatalog sichtbar).
$mainStart = (int)strpos($md['content'], '## Hauptmatrix (Gruppenfamilien)');
$rawStart = (int)strpos($md['content'], '## Rohmatrix');
$mainMatrix = substr($md['content'], $mainStart, $rawStart - $mainStart);
$rawMatrixMd = substr($md['content'], $rawStart);
assertContainsText('| Assistenten |', $mainMatrix, 'team family is one aggregated column in the main matrix.');
assertContainsText('| Filzmann Assistenzplanung · Einsatzbegleitung |', $mainMatrix, 'eb-role family is one aggregated column in the main matrix.');
assertContainsText('| Team Gemischt |', $mainMatrix, 'mixed-role family is one aggregated column in the main matrix.');
assertSameValue(false, str_contains($mainMatrix, '| flz-ASN-Ada |'), 'team members are not individual columns in the main matrix.');
assertSameValue(false, str_contains($mainMatrix, '| flz-ASN-Berta |'), 'team members are not individual columns in the main matrix.');
assertSameValue(false, str_contains($mainMatrix, '| flz-EB-Ada |'), 'eb family members are not individual columns in the main matrix.');
assertSameValue(false, str_contains($mainMatrix, '| flz-MIX-A |'), 'mixed family members are not individual columns in the main matrix.');
assertSameValue(false, str_contains($mainMatrix, '| flz-MIX-B |'), 'mixed family members are not individual columns in the main matrix.');
// Aggregierte Familienzellen bleiben pruefbar: Teilbelegung (n/m) und Konflikte (gemischt)
assertContainsText('X (1/2)', $mainMatrix, 'partial family coverage stays visible in the main matrix.');
assertContainsText('gemischt (2/2)', $mainMatrix, 'conflicting family values stay visible in the main matrix.');
// Bereichsgruppen ohne eigene Spalte, Rollengruppen und einfache Gruppen mit eigener Spalte
assertSameValue(false, str_contains($mainMatrix, '| Bereich · Nordost |'), 'area groups must not get their own export column.');
assertContainsText('| Rolle · Büroorganisation |', $mainMatrix, 'role groups stay export columns.');
assertContainsText('| Betriebsrat |', $mainMatrix, 'plain groups stay export columns.');
assertContainsText('## Rohmatrix', $md['content'], 'markdown should retain the complete auditable raw matrix.');
assertContainsText('| flz-ASN-Ada |', $rawMatrixMd, 'raw matrix keeps individual team columns.');
assertContainsText('| flz-ASN-Berta |', $rawMatrixMd, 'raw matrix keeps individual team columns.');
assertContainsText('| flz-EB-Ada |', $rawMatrixMd, 'raw matrix keeps individual eb columns.');

// Hauptmatrix sieht aus wie die Browser-Matrix: App-Abschnitte mit Abdeckung und Anzahl,
// Spalten Berechtigung | BR-Freigabe | Gruppenspalten, Zeilenlabel = fachliches Detail,
// Zellen mit denselben Glyphen wie im UI (Erlaubt -> X, Verweigert -> ✗).
assertContainsText('| Berechtigung | BR-Freigabe |', $mainMatrix, 'Hauptmatrix startet mit den Matrix-Spalten Berechtigung und BR-Freigabe.');
assertContainsText('### Dateien', $mainMatrix, 'App-Abschnitt mit Anzeigename aus dem Inventar.');
assertContainsText('### brsprechstundenbuch', $mainMatrix, 'App ohne Inventar-Label faellt auf die App-ID zurueck.');
assertContainsText('3 Berechtigungen', $mainMatrix, 'App-Abschnitte zeigen die Berechtigungsanzahl wie im UI.');
assertContainsText('Nextcloud-Default', $mainMatrix, 'Kern-Apps ohne Detailadapter werden als Nextcloud-Default ausgewiesen.');
assertContainsText('| Weitere BR-Mitglieder einladen | NEW |', $mainMatrix, 'Zeilenlabel ist die fachliche Detailbeschreibung, danach der BR-Freigabe-Status.');
assertContainsText('| Freigabe-Test | NEW | - | - | - | - | X | ✗ |', $mainMatrix, 'Zellen nutzen die UI-Glyphen: Erlaubt wird zu X, Verweigert zu ✗.');
assertSameValue(false, str_contains($mainMatrix, '| Objekttyp |'), 'Hauptmatrix verzichtet auf die Metadaten-Spalten der Rohmatrix.');
assertContainsText('<table>', $html['content'], 'html export should contain table');
assertContainsText('Organisationsvertrag: VALID', $html['content'], 'html should identify its canonical organization source.');
assertContainsText('<th scope="col">Bedingung</th>', $html['content'], 'html should expose access conditions as their own column.');
assertSameValue(false, str_contains($html['content'], '<td>test:files-policy</td><td>test:files-policy</td>'), 'HTML rows must align one-to-one with their declared evidence columns.');
assertContainsText('Hauptmatrix (Gruppenfamilien)', $html['content'], 'html should lead with the summarized group-family matrix.');
assertContainsText('title="flz-ASN-Ada: X"', $html['content'], 'html should retain the raw value on the individual team column.');
assertContainsText('<h2>Rohmatrix</h2>', $html['content'], 'html should retain the complete auditable raw matrix.');
// HTML-Hauptmatrix wie die Browser-Matrix gerendert
$htmlMainStart = (int)strpos($html['content'], 'Hauptmatrix');
$htmlRawStart = (int)strpos($html['content'], '<h2>Rohmatrix</h2>');
$htmlMain = substr($html['content'], $htmlMainStart, $htmlRawStart - $htmlMainStart);
assertContainsText('<th scope="col">Berechtigung</th>', $htmlMain, 'HTML-Hauptmatrix startet mit der Spalte Berechtigung.');
assertContainsText('<th scope="col">BR-Freigabe</th>', $htmlMain, 'HTML-Hauptmatrix hat die Spalte BR-Freigabe wie im UI.');
assertContainsText('<h3>Dateien', $htmlMain, 'HTML-Hauptmatrix gruppiert nach App-Abschnitten.');
assertContainsText('<td class="pm-cell pm-cell-allow"', $htmlMain, 'Erlaubt-Zellen tragen eine gruene Klasse wie im UI.');
assertContainsText('<td class="pm-cell pm-cell-deny"', $htmlMain, 'Verweigert-Zellen tragen eine rote Klasse wie im UI.');
assertContainsText('>X</td>', $htmlMain, 'Erlaubt wird als X exportiert.');
assertContainsText('>✗</td>', $htmlMain, 'Verweigert wird als ✗ exportiert.');
assertContainsText('<style>', $html['content'], 'HTML-Export enthaelt eigenes Tabellen-Styling.');
assertContainsText('<h2>Legende</h2>', $html['content'], 'HTML-Export enthaelt die Legende wie im UI.');
foreach ([$json['content'], $csv['content'], $md['content'], $html['content']] as $content) {
    assertSameValue(false, str_contains($content, '/Personal/Akte'), 'Default exports must redact concrete shared paths in every format.');
    assertContainsText('[Pfad redigiert 1]', $content, 'Redacted exports should keep distinct auditable placeholders.');
}
assertSameValue(false, str_contains($json['content'], '/Removed/Folder'), 'JSON must also redact paths that occur only in a removed baseline diff.');
assertSameValue(false, str_contains($md['content'], '/Removed/Folder'), 'Markdown must also redact paths that occur only in a removed baseline diff.');
assertContainsText('[Pfad redigiert 2]', $json['content'], 'Removed path-only diffs should receive a neutral export-local alias.');

// CSV-Formel-Injection: Zellwerte mit =,+,-,@,Tab,CR duerfen nicht als Formel interpretierbar exportiert werden.
$evilSnapshot = new Snapshot(
    'pm-evil',
    '2026-07-05T12:00:00+00:00',
    '34.0.0',
    ['=HYPERLINK("https://evil.example","x")', "@SUM(1+1)", "+cmd|' /C calc'!A0", '-2+3'],
    [['app_id' => 'files', 'display_name' => 'Dateien', 'version' => '1.0', 'source' => 'shipped', 'restricted' => false, 'groups' => []]],
    [
        new MatrixRow('App', 'files', '=HYPERLINK("https://evil.example","x")', 'App-Nutzung', 'App-Verfuegbarkeit', 'APPROVED', 'core-app-config', 'high', [
            '=HYPERLINK("https://evil.example","x")' => 'X',
            "@SUM(1+1)" => 'R',
            "+cmd|' /C calc'!A0" => 'W',
            '-2+3' => '-',
        ]),
    ],
    [], [], [], [], []
);
$evilCsv = $service->export($evilSnapshot, 'csv');
assertContainsText("'=HYPERLINK", $evilCsv['content'], 'CSV cells starting with = must be neutralized with a text marker.');
assertContainsText("'@SUM", $evilCsv['content'], 'CSV cells starting with @ must be neutralized.');
assertContainsText("'+cmd", $evilCsv['content'], 'CSV cells starting with + must be neutralized.');
assertSameValue(false, (bool)preg_match('/^["\']?[-+@=]/m', $evilCsv['content']), 'No CSV line may start with a formula prefix.');
$normalCsv = $service->export($snapshot, 'csv');
assertContainsText('Dateien', $normalCsv['content'], 'Ordinary cell values must stay unchanged.');

$unredactedService = new ExportService(new ExportTestConfig(['json'], false));
assertContainsText('/Personal/Akte', $unredactedService->export($snapshot, 'json')['content'], 'An explicit administrative opt-out should retain paths in the protected export.');
assertContainsText('/Removed/Folder', $unredactedService->export($snapshot, 'json')['content'], 'An explicit opt-out should also retain path-only diff details.');

$restrictedService = new ExportService(new ExportTestConfig(['md']));
assertSameValue(['md'], $restrictedService->allowedFormats(), 'The UI/API contract should expose only configured export formats.');
assertContainsText('# Berechtigungsmatrix Nextcloud', $restrictedService->export($snapshot, 'markdown')['content'], 'markdown alias should honor the canonical md policy.');
try {
    $restrictedService->export($snapshot, 'json');
    throw new RuntimeException('Disabled export formats must not be generated.');
} catch (ExportFormatNotAllowedException $e) {
    assertSameValue('Exportformat ist nicht freigegeben.', $e->getMessage(), 'Disabled formats need a safe error message.');
}

try {
    $service->export($snapshot, 'pdf');
    throw new RuntimeException('Unimplemented export formats must not be accepted.');
} catch (InvalidArgumentException $e) {
    assertSameValue('Exportformat nicht unterstuetzt.', $e->getMessage(), 'Unimplemented formats need a distinct validation error.');
}


// CSV is a spreadsheet presentation; JSON remains the lossless machine format.
foreach ([
    '=1+1',
    '+SUM(1,1)',
    '-2+3',
    '@SUM(1,1)',
    "\t=1+1",
    "\r=1+1",
    "\n=1+1",
    ' =1+1',
    'Normal group',
    "'Literal quote",
    'prefix\\",=1+1,tail',
    "prefix\\\",=1+1,tail\nsecond line",
    'prefix,"quoted",tail',
] as $text)
{
    $untrustedSnapshot = new Snapshot(
        'pm-csv-synthetic',
        '2026-11-30T00:00:00+00:00',
        '35.0.0',
        [$text],
        [],
        [new MatrixRow('Policy', 'core', $text, 'Read', 'Read', 'APPROVED', 'synthetic', 'high', [$text => 'X'])],
    );
    $csvContent = $service->export($untrustedSnapshot, 'csv')['content'];
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, $csvContent);
    rewind($stream);
    $csvHeader = fgetcsv($stream, 0, ',', '"', '');
    $csvRow = fgetcsv($stream, 0, ',', '"', '');
    assertSameValue(false, fgetcsv($stream, 0, ',', '"', ''), 'CSV content must contain exactly the declared header and data row.');
    fclose($stream);
    $dangerous = preg_match('/^[\x00-\x20]*[=+\-@]/', $text) === 1;
    $expected = $dangerous ? "'" . $text : $text;
    assertSameValue(13, count($csvHeader), 'CSV quoting must preserve one header cell per declared column.');
    assertSameValue(13, count($csvRow), 'CSV quoting must preserve one data cell per declared column.');
    assertSameValue($expected, $csvHeader[8], 'CSV group headers must be passive text without discarding their source value.');
    assertSameValue($expected, $csvRow[2], 'CSV data cells must be passive text without discarding their source value.');
    $jsonContent = json_decode($service->export($untrustedSnapshot, 'json')['content'], true, 512, JSON_THROW_ON_ERROR);
    assertSameValue($text, $jsonContent['groups'][0], 'The JSON export must preserve the original group value.');
    assertSameValue($text, $jsonContent['matrix'][0]['object'], 'The JSON export must preserve the original object value.');
}

// Apps-Positivliste: eigene Exportformate apps-csv und apps-pdf (nur aktivierte Apps).
$appsService = new ExportService(new ExportTestConfig(['apps-csv', 'apps-pdf']));
$appsCsv = $appsService->export($snapshot, 'apps-csv');
assertSameValue('text/csv; charset=utf-8', $appsCsv['content_type'], 'apps-csv muss einen CSV-Content-Type liefern.');
assertSameValue(true, str_ends_with($appsCsv['filename'], '.csv'), 'apps-csv-Dateiname muss auf .csv enden.');
$appsStream = fopen('php://temp', 'w+');
fwrite($appsStream, $appsCsv['content']);
rewind($appsStream);
$appsHeader = fgetcsv($appsStream, 0, ',', '"', '');
$appsRow = fgetcsv($appsStream, 0, ',', '"', '');
assertSameValue(['App-ID', 'App', 'Version', 'Quelle', 'Gruppenbeschraenkt', 'Gruppen'], $appsHeader, 'apps-csv-Header muss die App-Spalten deklarieren.');
assertSameValue('files', $appsRow[0], 'apps-csv muss die aktivierte App als Zeile liefern.');
assertSameValue('Dateien', $appsRow[1], 'apps-csv muss den Anzeigenamen liefern.');
assertSameValue(false, fgetcsv($appsStream, 0, ',', '"', ''), 'apps-csv darf nur Header + eine Zeile pro aktivierter App enthalten.');
fclose($appsStream);

$appsPdf = $appsService->export($snapshot, 'apps-pdf');
assertSameValue('application/pdf', $appsPdf['content_type'], 'apps-pdf muss einen PDF-Content-Type liefern.');
assertSameValue(true, str_ends_with($appsPdf['filename'], '.pdf'), 'apps-pdf-Dateiname muss auf .pdf enden.');
assertSameValue(true, str_starts_with($appsPdf['content'], '%PDF-'), 'apps-pdf muss ein PDF-Dokument beginnen.');
assertSameValue(true, str_contains($appsPdf['content'], '%%EOF'), 'apps-pdf muss ein PDF-Ende enthalten.');
assertSameValue(true, str_contains($appsPdf['content'], 'files'), 'apps-pdf muss die App-ID enthalten.');
assertSameValue(true, str_contains($appsPdf['content'], 'Dateien'), 'apps-pdf muss den Anzeigenamen enthalten.');

// Nicht freigegebene App-Formate bleiben abgelehnt.
$denied = false;
try {
    $restrictedService->export($snapshot, 'apps-csv');
} catch (ExportFormatNotAllowedException) {
    $denied = true;
}
assertSameValue(true, $denied, 'apps-csv darf ohne Allowlist-Freigabe nicht exportierbar sein.');

echo "ExportService tests passed\n";
