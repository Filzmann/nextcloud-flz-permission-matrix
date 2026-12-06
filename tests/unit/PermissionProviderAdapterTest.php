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
assertSameValue(['AND', 'AND', '-'], array_values($rows[0]->cells()), 'AND policies must not be presented as independent group grants.');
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
assertSameValue(['AND', '-'], array_values($adminRows[2]->cells()), 'UND mit self(): die Gruppe projiziert als AND, das self landet im Residuum.');
assertSameValue('Eigene Person oder eigenes Objekt', $adminRows[2]->accessRules()[0]->toArray()['condition_text_residual'], 'Das Residuum enthaelt nur noch den nicht durch Zellen gedeckten Anteil.');
assertSameValue(false, str_contains(implode(' ', $adminRows[2]->warnings()), 'Akteursbedingung'), 'UND mit projizierbarer Gruppe darf keine Akteurs-Warnung erzeugen.');
assertSameValue('UNKNOWN', $rows[4]->status(), 'A failing provider must produce visible unknown coverage.');
assertSameValue(['?', '?', '?'], array_values($rows[4]->cells()), 'A failing provider must not synthesize denies or grants.');
assertSameValue(false, str_contains(implode(' ', $rows[4]->warnings()), 'private failure detail'), 'Provider exceptions must not leak internal details.');
assertSameValue(false, str_contains(implode(' ', $result->warnings()), 'empty_inventory'), 'An explicitly complete empty permission inventory must not be mislabeled incomplete.');

echo 'Permission provider adapter tests passed' . PHP_EOL;
