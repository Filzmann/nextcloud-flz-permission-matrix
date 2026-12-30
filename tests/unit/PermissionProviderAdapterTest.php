<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\Adapter\PermissionProviderAdapter;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionCondition;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProvider;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderDescriptor;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderResult;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionRule;
use OCA\FlzPermissionMatrix\Service\InventoryService;
use OCA\FlzPermissionMatrix\Service\PermissionProviderSourceInterface;

final class PermissionProviderInventory extends InventoryService {
    public function __construct() {}
    public function groups(): array { return ['ad-team-a', 'ad-team-b', 'other']; }
    public function enabledAppIds(): array { return ['flzplaner', 'failing_app', 'flz_permission_matrix', 'empty_inventory']; }
}

$provider = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('flzplaner', 'Filzmann Assistenzplanung', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult {
        return new PermissionProviderResult([
            new PermissionRule('Schedule', 'Duty schedule', 'Coordination', 'schedule.coordinate', 'Coordinate', 'allow', 'all-teams', PermissionCondition::all([
                PermissionCondition::group('ad-team-a'),
                PermissionCondition::group('ad-team-b'),
            ]), 'flzplaner:policy', 'high'),
            new PermissionRule('Schedule', 'Duty schedule', 'Own entry', 'schedule.own.read', 'Read own', 'allow', 'own-entry', PermissionCondition::self(), 'flzplaner:policy', 'high'),
            new PermissionRule('Schedule', 'Duty schedule', 'Signed in', 'schedule.read', 'Read', 'allow', 'app', PermissionCondition::authenticated(), 'flzplaner:policy', 'high'),
            new PermissionRule('Schedule', 'Duty schedule', 'Temporary administration', 'schedule.admin', 'Administer', 'allow', 'app', PermissionCondition::all([
                PermissionCondition::nextcloudAdmin(),
                PermissionCondition::temporaryAppAdminGrant(),
            ]), 'flzplaner:policy', 'high'),
        ]);
    }
};
$failing = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('failing_app', 'Failing app', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult { throw new RuntimeException('private failure detail'); }
};
$own = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('flz_permission_matrix', 'Berechtigungsmatrix', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult { throw new RuntimeException('The local access adapter already projects these rules.'); }
};
$empty = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('empty_inventory', 'Empty inventory', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult { return new PermissionProviderResult([]); }
};
$source = new class($provider, $failing, $own, $empty) implements PermissionProviderSourceInterface {
    public function __construct(private PermissionProvider $provider, private PermissionProvider $failing, private PermissionProvider $own, private PermissionProvider $empty) {}
    public function providers(): array { return ['flzplaner' => $this->provider, 'failing_app' => $this->failing, 'flz_permission_matrix' => $this->own, 'empty_inventory' => $this->empty]; }
    public function registrationFailures(): array { return []; }
    public function hasProvider(string $appId): bool { return in_array($appId, ['flzplaner', 'failing_app'], true); }
};

$result = (new PermissionProviderAdapter(new PermissionProviderInventory(), $source))->collect();
$rows = $result->rows();

assertSameValue(5, count($rows), 'Every provider rule plus a visible provider failure row must be returned.');
assertSameValue(['X', 'X', '-'], array_values($rows[0]->cells()), 'UND aus zwei Gruppen projiziert als einfaches X — der Detailtext formuliert die Bedingung bereits, kein UND in der Zelle.');
assertSameValue(['-', '-', '-'], array_values($rows[1]->cells()), 'Self-Bedingungen sind keine Gruppenrechte und bleiben leer (-), nie ein Kreuz.');
assertSameValue('self', $rows[1]->accessRules()[0]->toArray()['condition']['operator'], 'Self semantics must remain machine-readable.');
assertSameValue(['-', '-', '-'], array_values($rows[2]->cells()), 'Authenticated-Bedingungen sind keine Gruppenrechte und bleiben leer (-).');
assertSameValue(['-', '-', '-'], array_values($rows[3]->cells()), 'Admin-Freigabe-Bedingungen sind keine Gruppenrechte und bleiben leer (-).');
assertContainsText('Nextcloud-Administration UND Aktive zeitlich begrenzte App-Adminfreigabe', $rows[3]->accessRules()[0]->conditionText(), 'The combined temporary admin condition must remain explicit.');

// Reines nextcloud-admin ist kein Gruppenrecht, sondern genau die admin-Spalte:
// es projiziert als X auf die native admin-Gruppe und erzeugt keine Akteurs-Warnung.
final class PermissionProviderAdminInventory extends InventoryService {
    public function __construct() {}
    public function groups(): array { return ['BR-Mitglieder', 'admin']; }
    public function enabledAppIds(): array { return ['brsprechstundenbuch']; }
}
$adminProvider = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('brsprechstundenbuch', 'BR-Sprechstundenbuch', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult {
        return new PermissionProviderResult([
            new PermissionRule('Administration', 'Bereichskonfiguration', 'Aktive Bereiche verwalten', 'brsprechstundenbuch.bereiche.manage', 'Bereiche konfigurieren', 'allow', 'app-settings', PermissionCondition::nextcloudAdmin(), 'brsprechstundenbuch:SprechstundenAccessService', 'high'),
            new PermissionRule('Administration', 'Gremiengruppe', 'Gruppe konfigurieren', 'brsprechstundenbuch.membership.configure', 'Gremiengruppe konfigurieren', 'allow', 'app-settings', PermissionCondition::group('BR-Mitglieder'), 'brsprechstundenbuch:SprechstundenAccessService', 'high'),
            new PermissionRule('Sprechstundenbuch', 'Bearbeiter einladen', 'Weitere BR-Mitglieder einladen', 'brsprechstundenbuch.invite', 'Bearbeiter einladen', 'allow', 'app', PermissionCondition::all([
                PermissionCondition::group('BR-Mitglieder'),
                PermissionCondition::self(),
            ]), 'brsprechstundenbuch:SprechstundenAccessService', 'high'),
        ]);
    }
};
$adminSource = new class($adminProvider) implements PermissionProviderSourceInterface {
    public function __construct(private PermissionProvider $provider) {}
    public function providers(): array { return ['brsprechstundenbuch' => $this->provider]; }
    public function registrationFailures(): array { return []; }
    public function hasProvider(string $appId): bool { return $appId === 'brsprechstundenbuch'; }
};
$adminRows = (new PermissionProviderAdapter(new PermissionProviderAdminInventory(), $adminSource))->collect()->rows();
assertSameValue(['-', 'X'], array_values($adminRows[0]->cells()), 'Reines nextcloud-admin projiziert als X in der admin-Spalte.');
assertSameValue(false, str_contains(implode(' ', $adminRows[0]->warnings()), 'Akteursbedingung'), 'Eine reine nextcloud-admin-Bedingung darf keine Akteurs-Warnung erzeugen.');
assertSameValue('nextcloud-admin', $adminRows[0]->accessRules()[0]->toArray()['condition']['operator'], 'Die Maschinenlesbarkeit des Operators bleibt erhalten.');
assertSameValue(['X', '-'], array_values($adminRows[1]->cells()), 'Gruppenbedingungen projizieren weiterhin unveraendert.');
assertSameValue(['X', '-'], array_values($adminRows[2]->cells()), 'UND aus Gruppe + self(): die Gruppe projiziert als X, self ist durch die Zelle gedeckt.');
assertSameValue('', $adminRows[2]->accessRules()[0]->toArray()['condition_text_residual'], 'Kein Residuum, wenn neben der Gruppe nur self steht.');
assertSameValue(false, str_contains(implode(' ', $adminRows[2]->warnings()), 'Akteursbedingung'), 'UND mit projizierbarer Gruppe darf keine Akteurs-Warnung erzeugen.');
assertSameValue('UNKNOWN', $rows[4]->status(), 'A failing provider must produce visible unknown coverage.');
assertSameValue(['?', '?', '?'], array_values($rows[4]->cells()), 'A failing provider must not synthesize denies or grants.');
assertSameValue(false, str_contains(implode(' ', $rows[4]->warnings()), 'private failure detail'), 'Provider exceptions must not leak internal details.');
assertSameValue(false, str_contains(implode(' ', $result->warnings()), 'empty_inventory'), 'An explicitly complete empty permission inventory must not be mislabeled incomplete.');

// Gruppen-Berechtigungsmodell (flz_shared/group-permission-model V1): own/group/foreign-Zeilen
// werden als eigene Matrixzeilen gerendert — Operationen als Berechtigungsart, Scope in der Regel.
final class PermissionProviderModelInventory extends InventoryService {
    public function __construct() {}
    public function groups(): array { return ['BR-Mitglieder', 'Team Ada']; }
    public function enabledAppIds(): array { return ['brsprechstundenbuch']; }
}
$modelProvider = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('brsprechstundenbuch', 'BR-Sprechstundenbuch', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult {
        return new PermissionProviderResult([], true, [], [
            'contract' => 'flz_shared/group-permission-model',
            'contract_version' => '1.0',
            'app_id' => 'brsprechstundenbuch',
            'app_label' => 'BR-Sprechstundenbuch',
            'lines' => [
                [
                    'object_type' => 'Sprechstundeneintrag', 'object_label' => 'Sprechstundeneintrag',
                    'detail' => 'Eigene Einträge lesen, bearbeiten, löschen', 'scope' => 'own',
                    'operations' => ['read', 'write', 'delete'], 'condition' => ['operator' => 'self'],
                    'source' => 'brsprechstundenbuch:AccessService', 'confidence' => 'high',
                ],
                [
                    'object_type' => 'Sprechstundeneintrag', 'object_label' => 'Sprechstundeneintrag',
                    'detail' => 'Einträge der eigenen Gruppe bearbeiten', 'scope' => 'group',
                    'operations' => ['read', 'write'], 'condition' => ['operator' => 'group', 'group_id' => 'BR-Mitglieder'],
                    'source' => 'brsprechstundenbuch:AccessService', 'confidence' => 'high',
                ],
                [
                    'object_type' => 'Sprechstundeneintrag', 'object_label' => 'Sprechstundeneintrag',
                    'detail' => 'Fremde Einträge nur lesen', 'scope' => 'foreign',
                    'operations' => ['read'], 'condition' => ['operator' => 'group', 'group_id' => 'Team Ada'],
                    'source' => 'brsprechstundenbuch:AccessService', 'confidence' => 'high',
                ],
            ],
        ]);
    }
};
$modelSource = new class($modelProvider) implements PermissionProviderSourceInterface {
    public function __construct(private PermissionProvider $provider) {}
    public function providers(): array { return ['brsprechstundenbuch' => $this->provider]; }
    public function registrationFailures(): array { return []; }
    public function hasProvider(string $appId): bool { return $appId === 'brsprechstundenbuch'; }
};
$modelRows = (new PermissionProviderAdapter(new PermissionProviderModelInventory(), $modelSource))->collect()->rows();
assertSameValue(6, count($modelRows), 'Jede Operation einer Modell-Zeile wird eine eigene Matrixzeile (3+2+1).');
assertSameValue('Sprechstundeneintrag lesen', $modelRows[0]->permissionType(), 'Die Berechtigungsart trägt Objekt + Operation, z. B. „Sprechstundeneintrag lesen“.');
assertSameValue('Sprechstundeneintrag löschen', $modelRows[2]->permissionType(), 'Auch die dritte Operation der own-Zeile ist eine eigene Zeile.');
assertSameValue('Sprechstundeneintrag schreiben', $modelRows[4]->permissionType(), 'Operationen bleiben einzeln ablesbar (read/write als eigene Zeilen).');
assertSameValue('own', $modelRows[0]->accessRules()[0]->toArray()['scope'], 'Scope own bleibt maschinenlesbar.');
assertSameValue(['-', '-'], array_values($modelRows[0]->cells()), 'own (self) ist kein Gruppenrecht und bleibt leer (-).');
assertSameValue(['-', '-'], array_values($modelRows[2]->cells()), 'Auch die delete-Operation der own-Zeile bleibt leer (-).');
assertSameValue(['X', '-'], array_values($modelRows[3]->cells()), 'group-Zeile projiziert X auf die Gruppe.');
assertSameValue('group', $modelRows[3]->accessRules()[0]->toArray()['scope'], 'Scope group in der Regel.');
assertSameValue(['X', '-'], array_values($modelRows[4]->cells()), 'Zweite group-Operation projiziert ebenfalls X.');
assertSameValue(['-', 'X'], array_values($modelRows[5]->cells()), 'foreign-Zeile projiziert X auf die fremde Gruppe.');

// Fail-closed: unbekannter Scope/Operation oder falsche Vertragsversion landet als UNKNOWN-Zeile, nie als Fantasie-Recht
$badModelProvider = new class implements PermissionProvider {
    public function descriptor(): PermissionProviderDescriptor {
        return new PermissionProviderDescriptor('brsprechstundenbuch', 'BR-Sprechstundenbuch', '1.0', ['permissions']);
    }
    public function collect(): PermissionProviderResult {
        return new PermissionProviderResult([], true, [], [
            'contract' => 'flz_shared/group-permission-model', 'contract_version' => '1.0',
            'app_id' => 'brsprechstundenbuch', 'app_label' => 'BR-Sprechstundenbuch',
            'lines' => [[
                'object_type' => 'X', 'object_label' => 'X', 'detail' => 'd', 'scope' => 'admin',
                'operations' => ['read'], 'condition' => ['operator' => 'self'], 'source' => 's', 'confidence' => 'high',
            ]],
        ]);
    }
};
$badSource = new class($badModelProvider) implements PermissionProviderSourceInterface {
    public function __construct(private PermissionProvider $provider) {}
    public function providers(): array { return ['brsprechstundenbuch' => $this->provider]; }
    public function registrationFailures(): array { return []; }
    public function hasProvider(string $appId): bool { return true; }
};
$badRows = (new PermissionProviderAdapter(new PermissionProviderModelInventory(), $badSource))->collect()->rows();
assertSameValue(1, count($badRows), 'Ein ungültiges Modell erzeugt genau eine UNKNOWN-Zeile.');
assertSameValue('UNKNOWN', $badRows[0]->status(), 'Ungültiges Modell ist fail-closed UNKNOWN.');
assertSameValue(['?', '?'], array_values($badRows[0]->cells()), 'Ungültiges Modell synthetisiert keine Rechte.');

echo 'Permission provider adapter tests passed' . PHP_EOL;
