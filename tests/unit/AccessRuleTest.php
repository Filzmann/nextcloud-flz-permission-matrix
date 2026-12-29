<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\Model\AccessCondition;
use OCA\FlzPermissionMatrix\Model\AccessRule;

$rule = new AccessRule(
    'team.coordinate',
    'allow',
    'team:A1',
    AccessCondition::all([
        AccessCondition::group('flz-ASN-A1'),
        AccessCondition::any([
            AccessCondition::group('flz-EB-Koordination'),
            AccessCondition::group('flz-EB-Vertretung'),
        ]),
    ]),
    'flzplaner:test-policy',
    'high'
);
$payload = $rule->toArray();

assertSameValue(
    '(Gruppe flz-ASN-A1 UND (Gruppe flz-EB-Koordination ODER Gruppe flz-EB-Vertretung))',
    $rule->conditionText(),
    'Nested AND/OR conditions should remain understandable without losing raw group IDs.'
);
assertSameValue($payload, AccessRule::get($payload)->toArray(), 'access rules should round-trip through their public payload.');

// Residuum: Gruppen- und nextcloud-admin-Bedingungen sind durch Zellen gedeckt
// (X/UND bzw. admin-Spalte); der Bedingungstext enthaelt nur, was darueber hinaus gilt.
assertSameValue('', $rule->conditionTextResidual(), 'Reine Gruppenbedingungen brauchen keinen Bedingungstext; die Zellen tragen X/UND.');
assertSameValue('', $payload['condition_text_residual'], 'Das Residuum muss im Payload serialisiert werden.');
assertSameValue($payload['condition_text_residual'], AccessRule::get($payload)->conditionTextResidual(), 'Das Residuum muss den Round-Trip ueberleben.');

$mixed = new AccessRule('p', 'allow', 's', AccessCondition::all([
    AccessCondition::group('BR-Mitglieder'),
    AccessCondition::self(),
]), 'src', 'high');
assertSameValue('', $mixed->conditionTextResidual(), 'Bei UND aus Gruppe + self ist self durch die X-Zelle gedeckt — kein doppelter Bedingungstext.');

$selfOnly = new AccessRule('p', 'allow', 's', AccessCondition::self(), 'src', 'high');
assertSameValue('Eigene Person oder eigenes Objekt', $selfOnly->conditionTextResidual(), 'Reines self ohne Gruppe behaelt seinen Bedingungstext (keine Zelle deckt es).');

$admin = new AccessRule('p', 'allow', 's', AccessCondition::nextcloudAdmin(), 'src', 'high');
assertSameValue('', $admin->conditionTextResidual(), 'Reines nextcloud-admin ist durch die admin-Spalte gedeckt.');

$grant = new AccessRule('p', 'allow', 's', AccessCondition::all([
    AccessCondition::nextcloudAdmin(),
    AccessCondition::temporaryAppAdminGrant(),
]), 'src', 'high');
assertSameValue('Aktive zeitlich begrenzte App-Adminfreigabe', $grant->conditionTextResidual(), 'Bei UND mit nextcloud-admin bleibt die Grant-Bedingung als Residuum stehen.');

$anyMixed = new AccessRule('p', 'allow', 's', AccessCondition::any([
    AccessCondition::group('A'),
    AccessCondition::self(),
]), 'src', 'high');
assertSameValue('(Gruppe A ODER Eigene Person oder eigenes Objekt)', $anyMixed->conditionTextResidual(), 'Bei ODER mit gemischten Kindern bleibt der volle Text erhalten.');

$anyGroups = new AccessRule('p', 'allow', 's', AccessCondition::any([
    AccessCondition::group('A'),
    AccessCondition::group('B'),
]), 'src', 'high');
assertSameValue('', $anyGroups->conditionTextResidual(), 'Reine Gruppen-ODER ist durch die X-Zellen gedeckt.');

try {
    AccessCondition::all([]);
    throw new RuntimeException('Empty condition groups must be rejected.');
} catch (InvalidArgumentException $e) {
    assertSameValue('Verknuepfte Bedingungen duerfen nicht leer sein.', $e->getMessage(), 'empty conditions need a safe validation error.');
}

echo 'AccessRule tests passed' . PHP_EOL;
