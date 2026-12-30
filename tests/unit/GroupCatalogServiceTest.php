<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\Service\GroupCatalogService;

$groups = [
    'Betriebsrat',
    'Datenschutzbeauftragte',
    'ASN-A',
    'ASN-B',
    'ASN-A-Urlaub',
    'custom-eb',
    'custom-pfk',
    'custom-area-north',
    'ASN-Team-mit-Bindestrich',
    'flz-ASN-ThoJa',
];
$organization = [
    'status' => 'VALID',
    'roles' => [
        'eb' => ['groupId' => 'custom-eb', 'label' => 'Einsatzbegleitung', 'shortLabel' => 'EB'],
        'pfk' => ['groupId' => 'custom-pfk', 'label' => 'Pflegefachkraft', 'shortLabel' => 'PFK'],
    ],
    'areas' => ['north' => ['groupId' => 'custom-area-north', 'label' => 'Büro Nord', 'shortLabel' => 'NO']],
    'identity_groups' => [
        'privacy_officer' => ['groupId' => 'Datenschutzbeauftragte', 'label' => 'Datenschutzbeauftragte', 'shortLabel' => 'DSB'],
    ],
    'definition' => ['teamGroupPrefix' => 'ASN-', 'teamLabelPrefix' => 'Assistenzteam'],
];
$catalog = (new GroupCatalogService())->catalog($groups, $organization);

$byKey = [];
foreach ($catalog as $entry) {
    $byKey[$entry['key']] = $entry;
}

assertSameValue(
    ['ASN-A', 'ASN-B'],
    $byKey['family:flzplaner_assistance_teams']['groups'],
    'Assistenzteam-Gruppen müssen verlustfrei zur Familie zusammengefasst werden; das Präfix kommt kanonisch aus dem Organisationsvertrag (teamGroupPrefix), nicht aus einem hartkodierten Muster.'
);
assertSameValue(1, $byKey['family:flzplaner_vacation_visibility']['count'], 'Urlaubssichtbarkeits-Gruppen brauchen eine eigene Familie.');
assertSameValue('Assistent*innen', $byKey['family:flzplaner_assistance_teams']['label'], 'Die Assistenzteam-Familie heißt kurz „Assistent*innen“ (2026-12-29, Simon).');
assertSameValue('Filzmann Assistenzplanung · Assistenznehmer-Teams', $byKey['family:flzplaner_assistance_teams']['full_label'], 'Die volle Familienbezeichnung bleibt als full_label für Dialoge erhalten.');
assertSameValue('Team A · Assistenz', $byKey['family:flzplaner_assistance_teams']['members'][0]['label'], 'Familienmitglieder müssen über das kanonische Präfix dekodiert werden.');
assertSameValue('A', $byKey['family:flzplaner_assistance_teams']['members'][0]['team'], 'Teamcode muss aus dem Grupp Präfix dekodiert werden.');
assertSameValue('EB', $byKey['custom-eb']['label'], 'Rollen-Spalten zeigen die Kurzform aus dem Organisationssnapshot (shortLabel, 2026-12-29, Simon).');
assertSameValue('Einsatzbegleitung', $byKey['custom-eb']['full_label'], 'Die vollständige Rollenbezeichnung bleibt als full_label erhalten.');
assertSameValue('PFK', $byKey['custom-pfk']['label'], 'Pflegefachkraft wird als PFK abgekürzt.');
assertSameValue('Pflegefachkraft', $byKey['custom-pfk']['full_label'], 'full_label der Rolle bleibt lesbar.');
assertSameValue('DSB', $byKey['Datenschutzbeauftragte']['label'], 'Identitätsgruppen wie Datenschutzbeauftragte bekommen eine Kurzform.');
assertSameValue('Datenschutzbeauftragte', $byKey['Datenschutzbeauftragte']['full_label'], 'full_label der Identitätsgruppe bleibt lesbar.');
assertSameValue('role', $byKey['custom-eb']['semantic_type'], 'Canonical role meaning must be explicit.');
assertSameValue('eb', $byKey['custom-eb']['semantic_key'], 'Technical group IDs must not replace semantic role keys.');
assertSameValue('Bereich · Büro Nord', $byKey['custom-area-north']['label'], 'Area labels must follow the canonical organization snapshot.');
assertSameValue('Bereich · Büro Nord', $byKey['custom-area-north']['full_label'], 'Areas ohne Kurzform liefern full_label = label.');
assertSameValue('KNOWN', $byKey['custom-area-north']['meaning_status'], 'Provider-backed group meaning must be marked as known.');
assertSameValue('flz_organization', $byKey['custom-eb']['source_app'], 'Known semantic groups must name the standalone organization provider.');
assertSameValue(
    ['ASN-Team-mit-Bindestrich'],
    $byKey['ASN-Team-mit-Bindestrich']['groups'],
    'Unbekannte Varianten (z. B. Bindestriche im Teamcode) bleiben als einzelne Rohgruppen sichtbar.'
);
assertSameValue(
    ['flz-ASN-ThoJa'],
    $byKey['flz-ASN-ThoJa']['groups'],
    'Gruppen ohne kanonisches Team-Präfix dürfen keiner Familie zugeordnet werden.'
);

// Ohne teamGroupPrefix im Organigramm darf keine Familie geraten werden.
$noPrefixCatalog = (new GroupCatalogService())->catalog($groups, [
    'status' => 'VALID',
    'roles' => [],
    'areas' => [],
    'definition' => [],
]);
$noPrefixKeys = array_column($noPrefixCatalog, 'key');
assertSameValue(false, in_array('family:flzplaner_assistance_teams', $noPrefixKeys, true), 'Ohne teamGroupPrefix im Vertrag darf keine Teamfamilie gebildet werden.');

$unknownCatalog = (new GroupCatalogService())->catalog($groups, ['status' => 'INVALID', 'roles' => [], 'areas' => []]);
$unknownByKey = [];
foreach ($unknownCatalog as $entry) {
    $unknownByKey[$entry['key']] = $entry;
}
assertSameValue(count($groups), count($unknownCatalog), 'An invalid provider must leave every raw group individually visible.');
assertSameValue(false, isset($unknownByKey['family:flzplaner_assistance_teams']), 'No family meaning may be inferred from an invalid provider.');
assertSameValue('UNKNOWN', $unknownByKey['custom-eb']['meaning_status'], 'Missing canonical meaning must be explicit.');
assertSameValue('custom-eb', $unknownByKey['custom-eb']['label'], 'Unknown meaning must not invent a semantic label.');

echo 'GroupCatalogService tests passed' . PHP_EOL;
