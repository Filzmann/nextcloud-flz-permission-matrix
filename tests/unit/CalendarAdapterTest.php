<?php

declare(strict_types=1);

namespace OCP {
    class Constants {
        public const PERMISSION_READ = 1;
        public const PERMISSION_UPDATE = 2;
        public const PERMISSION_DELETE = 4;
        public const PERMISSION_SHARE = 16;
        public const PERMISSION_ALL = 31;
    }
    interface IUser { public function getUID(); }
    interface IUserManager { public function callForSeenUsers(\Closure $callback); }
}

namespace OCP\Calendar {
    interface ICalendar {
        public function getKey(): string;
        public function getUri(): string;
        public function getDisplayName(): ?string;
        public function getPermissions(): int;
    }
    interface IManager {
        public function getCalendarsForPrincipal(string $principalUri, array $calendarUris = []): array;
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPermissionMatrix\Adapter\CalendarAdapter;
    use OCA\FlzPermissionMatrix\Service\InventoryService;
    use OCP\Calendar\ICalendar;
    use OCP\Calendar\IManager as ICalendarManager;
    use OCP\Constants;
    use OCP\IUser;
    use OCP\IUserManager;

    class CalendarFakeInventory extends InventoryService {
        public function __construct(private bool $calendarEnabled = true) {
        }
        public function groups(): array {
            return ['Betriebsrat', 'Datenschutzbeauftragte'];
        }
        public function isAppEnabled(string $appId): bool {
            return $appId === 'calendar' ? $this->calendarEnabled : false;
        }
    }

    function calendarStub(string $uri, ?string $displayName, int $permissions): ICalendar {
        return new class($uri, $displayName, $permissions) implements ICalendar {
            public function __construct(private string $uri, private ?string $name, private int $perms) {
            }
            public function getKey(): string { return $this->uri; }
            public function getUri(): string { return $this->uri; }
            public function getDisplayName(): ?string { return $this->name; }
            public function getPermissions(): int { return $this->perms; }
        };
    }

    function usersStub(array $uids): IUserManager {
        return new class($uids) implements IUserManager {
            public function __construct(private array $uids) {
            }
            public function callForSeenUsers(\Closure $callback): void {
                foreach ($this->uids as $uid) {
                    $callback(new class($uid) implements IUser {
                        public function __construct(private string $uid) {
                        }
                        public function getUID(): string { return $this->uid; }
                    });
                }
            }
        };
    }

    function managerStub(array $byPrincipal, array $throwing = []): ICalendarManager {
        return new class($byPrincipal, $throwing) implements ICalendarManager {
            public function __construct(private array $byPrincipal, private array $throwing) {
            }
            public function getCalendarsForPrincipal(string $principalUri, array $calendarUris = []): array {
                if (in_array($principalUri, $this->throwing, true)) {
                    throw new \RuntimeException('backend temporarily unavailable');
                }
                return $this->byPrincipal[$principalUri] ?? [];
            }
        };
    }

    // 1) Kalender-App deaktiviert: leeres Ergebnis, keine Zeilen.
    $adapter = new CalendarAdapter(new CalendarFakeInventory(false), usersStub(['anna']), managerStub([]));
    $result = $adapter->collect();
    if ($result->rows() !== [] || $result->adapterStatus() !== []) {
        throw new \RuntimeException('Bei deaktivierter calendar-App darf der Adapter nichts liefern.');
    }

    // 2) Aktiviert: je eine zusammengefasste Zeile für eigenen Kalender lesen/bearbeiten/teilen
    //    (selbstbezogen, Zellen -) sowie eine UNKNOWN-Zeile für fremde (geteilte) Kalender.
    //    Termininhalte sind keine Berechtigung und erscheinen nicht als Zeile.
    $adapter = new CalendarAdapter(
        new CalendarFakeInventory(true),
        usersStub(['anna', 'bert']),
        managerStub([
            'principals/users/anna' => [
                calendarStub('personal', 'Privater Kalender', Constants::PERMISSION_ALL),
                calendarStub('team', 'Teamkalender', 0),
            ],
            'principals/users/bert' => [],
        ], ['principals/users/bert'])
    );
    $result = $adapter->collect();
    $rows = $result->rows();
    if (count($rows) !== 4) {
        throw new \RuntimeException('Erwartet: lesen + bearbeiten + teilen (je eigene Zeile) + fremde Shares (UNKNOWN) = 4 Zeilen, got ' . count($rows));
    }
    $byPermission = [];
    foreach ($rows as $row) {
        $byPermission[$row->permissionType()] = $row;
    }
    $personal = $byPermission['Eigenen Kalender lesen'] ?? null;
    if ($personal === null
        || $personal->objectType() !== 'Calendar'
        || $personal->objectName() !== 'Persönlicher Kalender'
        || $personal->status() !== 'NEW'
        || $personal->confidence() !== 'high'
        || $personal->source() !== 'OCP\Calendar\IManager::getCalendarsForPrincipal') {
        throw new \RuntimeException('Zusammengefasste Zeile „Eigenen Kalender lesen" falsch.');
    }
    if ($personal->cells() !== ['Betriebsrat' => '-', 'Datenschutzbeauftragte' => '-']) {
        throw new \RuntimeException('Eigener Kalender ist selbstbezogen (kein Gruppenrecht): Zellen müssen -, keine ? mehr.');
    }
    if (!str_contains($personal->detail(), 'principals/users/')) {
        throw new \RuntimeException('Die Detail-Zeile muss den Principal-Bezug erklären.');
    }
    $write = $byPermission['Eigenen Kalender bearbeiten'] ?? null;
    if ($write === null
        || $write->status() !== 'NEW'
        || $write->confidence() !== 'high'
        || !str_contains($write->detail(), 'Termine')
        || $write->cells() !== ['Betriebsrat' => '-', 'Datenschutzbeauftragte' => '-']) {
        throw new \RuntimeException('Zeile „Eigenen Kalender bearbeiten" (Termine anlegen/ändern/löschen, selbstbezogen -) fehlt oder ist falsch.');
    }
    $shareOwn = $byPermission['Eigenen Kalender teilen'] ?? null;
    if ($shareOwn === null
        || $shareOwn->status() !== 'NEW'
        || $shareOwn->confidence() !== 'high'
        || $shareOwn->cells() !== ['Betriebsrat' => '-', 'Datenschutzbeauftragte' => '-']) {
        throw new \RuntimeException('Zeile „Eigenen Kalender teilen" (SHARE-Bit des Principals, selbstbezogen -) fehlt oder ist falsch.');
    }
    if (!str_contains($shareOwn->detail(), 'pro Principal und Kalender')) {
        throw new \RuntimeException('Teilen-Zeile muss sichtbar machen, dass das SHARE-Bit pro Principal und Kalender (ACL) vergeben ist.');
    }
    $foreign = $rows[3];
    if ($foreign->objectType() !== 'CalendarShare' || $foreign->status() !== 'UNKNOWN' || $foreign->confidence() !== 'low') {
        throw new \RuntimeException('Fremde-Share-Zeile muss UNKNOWN/low sein.');
    }
    if ($foreign->cells() !== ['Betriebsrat' => '?', 'Datenschutzbeauftragte' => '?']) {
        throw new \RuntimeException('Wer auf fremde Kalender zugreifen darf, ist share-basiert und nicht auslesbar: Zellen müssen ? bleiben.');
    }
    if (!str_contains($foreign->detail(), 'nicht auslesbar')) {
        throw new \RuntimeException('Fremde-Share-Zeile muss erklären, dass die Gruppen-Freigaben über den öffentlichen Vertrag nicht auslesbar sind (daher ?).');
    }
    if (!str_contains(implode(' ', $foreign->warnings()), 'Vollständigkeitsgrenze')) {
        throw new \RuntimeException('Fremde-Share-Zeile muss die Vollständigkeitsgrenze als Warnung tragen.');
    }
    $status = $result->adapterStatus();
    if (($status[0]['app_id'] ?? '') !== 'calendar' || ($status[0]['status'] ?? '') !== 'PARTIAL') {
        throw new \RuntimeException('Adapterstatus muss calendar/PARTIAL sein.');
    }
    if ($result->warnings() === []) {
        throw new \RuntimeException('Vollständigkeitsgrenze muss als Adapter-Warnung gemeldet sein.');
    }

    // 3) Kein bestätigter Lesezugriff: zusammengefasste Zeile UNKNOWN/low, Zellen bleiben -.
    $adapter = new CalendarAdapter(
        new CalendarFakeInventory(true),
        usersStub(['anna']),
        managerStub(['principals/users/anna' => [calendarStub('team', 'Teamkalender', 0)]])
    );
    $rows = $adapter->collect()->rows();
    $personal = $rows[0];
    if ($personal->permissionType() !== 'Eigenen Kalender lesen' || $personal->status() !== 'UNKNOWN' || $personal->confidence() !== 'low') {
        throw new \RuntimeException('Ohne bestätigten Lesezugriff muss die Lese-Zeile UNKNOWN/low sein.');
    }
    if ($personal->cells() !== ['Betriebsrat' => '-', 'Datenschutzbeauftragte' => '-']) {
        throw new \RuntimeException('Auch UNKNOWN bleibt selbstbezogen: Zellen -, keine ?.');
    }

    // 4) Viele Kalender: weiterhin genau EINE zusammengefasste Zeile (keine Truncation nötig).
    $many = [];
    for ($i = 0; $i < 55; $i++) {
        $many[] = calendarStub('cal-' . $i, 'Kalender ' . $i, Constants::PERMISSION_READ);
    }
    $adapter = new CalendarAdapter(
        new CalendarFakeInventory(true),
        usersStub(['anna']),
        managerStub(['principals/users/anna' => $many])
    );
    $result = $adapter->collect();
    if (count($result->rows()) !== 4) {
        throw new \RuntimeException('Auch bei vielen Kalendern genau 4 zusammengefasste Zeilen erwartet, got ' . count($result->rows()));
    }
    $readRows = array_filter($result->rows(), static fn($row) => $row->permissionType() === 'Eigenen Kalender lesen');
    if (count($readRows) !== 1) {
        throw new \RuntimeException('Persönliche Kalender müssen zu genau einer Lese-Zeile zusammengefasst werden, got ' . count($readRows));
    }

    echo 'FlzPermissionMatrix CalendarAdapter tests passed' . PHP_EOL;
}
