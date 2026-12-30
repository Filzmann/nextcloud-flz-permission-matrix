<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionCondition;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionOperation;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionRule;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionScope;

// Kanonische Operationen: lesen, schreiben, ausfuehren, loeschen
assertSameValue(
    ['read', 'write', 'execute', 'delete'],
    array_map(static fn(PermissionOperation $op): string => $op->value, PermissionOperation::cases()),
    'PermissionOperation muss genau die vier kanonischen Operationen read/write/execute/delete liefern.'
);
assertSameValue('lesen', PermissionOperation::Read->label(), 'Operation read heisst fachlich "lesen".');
assertSameValue('schreiben', PermissionOperation::Write->label(), 'Operation write heisst fachlich "schreiben".');
assertSameValue('ausführen', PermissionOperation::Execute->label(), 'Operation execute heisst fachlich "ausführen".');
assertSameValue('löschen', PermissionOperation::Delete->label(), 'Operation delete heisst fachlich "löschen".');

// Kanonische Scopes: eigene, gruppe, fremde
assertSameValue(
    ['own', 'group', 'foreign'],
    array_map(static fn(PermissionScope $scope): string => $scope->value, PermissionScope::cases()),
    'PermissionScope muss genau die drei kanonischen Scopes own/group/foreign liefern.'
);
assertSameValue('eigene', PermissionScope::Own->label(), 'Scope own heisst fachlich "eigene".');
assertSameValue('gruppe', PermissionScope::Group->label(), 'Scope group heisst fachlich "gruppe".');
assertSameValue('fremde', PermissionScope::Foreign->label(), 'Scope foreign heisst fachlich "fremde".');

// Legacy-/Freitext-Mapping auf die kanonischen Werte
assertSameValue('read', PermissionOperation::fromString('see')->value, 'Legacy "see" mappt auf read.');
assertSameValue('read', PermissionOperation::fromString('view')->value, 'Legacy "view" mappt auf read.');
assertSameValue('write', PermissionOperation::fromString('edit')->value, 'Legacy "edit" mappt auf write.');
assertSameValue('write', PermissionOperation::fromString('create')->value, 'Legacy "create" mappt auf write.');
assertSameValue('execute', PermissionOperation::fromString('run')->value, 'Legacy "run" mappt auf execute.');
assertSameValue('delete', PermissionOperation::fromString('remove')->value, 'Legacy "remove" mappt auf delete.');
assertSameValue(null, PermissionOperation::fromString('superadmin'), 'Unbekannte Operation mappt auf null (fail-closed).');
assertSameValue(null, PermissionOperation::fromString(''), 'Leere Operation mappt auf null.');

assertSameValue('own', PermissionScope::fromString('self')->value, 'Legacy "self" mappt auf own.');
assertSameValue('group', PermissionScope::fromString('team')->value, 'Legacy "team" mappt auf group.');
assertSameValue('foreign', PermissionScope::fromString('other')->value, 'Legacy "other" mappt auf foreign.');
assertSameValue(null, PermissionScope::fromString('everything'), 'Unbekannter Scope mappt auf null (fail-closed).');

// PermissionRule leitet kanonische Operation/Scope additiv aus den freien Feldern ab
$rule = new PermissionRule(
    'brtop',
    'brtermine',
    'Termin lesen',
    'see',
    'Lesen',
    'allow',
    'self',
    PermissionCondition::authenticated(),
    'brtop:test-policy',
    'high'
);
assertSameValue('read', $rule->operation()?->value, 'PermissionRule mappt freies permission-Feld auf kanonische Operation.');
assertSameValue('own', $rule->canonicalScope()?->value, 'PermissionRule mappt freien scope auf kanonischen Scope.');

$unknown = new PermissionRule(
    'brtop',
    'brtermine',
    'Detail',
    'superadmin',
    'Superadmin',
    'allow',
    'everything',
    PermissionCondition::authenticated(),
    'brtop:test-policy',
    'low'
);
assertSameValue(null, $unknown->operation(), 'Unbekannte Operation in PermissionRule bleibt null (kein Fantasiewert).');
assertSameValue(null, $unknown->canonicalScope(), 'Unbekannter Scope in PermissionRule bleibt null (kein Fantasiewert).');
