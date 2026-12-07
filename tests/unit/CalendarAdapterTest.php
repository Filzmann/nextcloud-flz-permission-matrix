<?php

declare(strict_types=1);

namespace OCP {
    class Constants {
        public const PERMISSION_READ = 1;
        public const PERMISSION_UPDATE = 2;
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

    // 2) Aktiviert: Termininhalte-Zeile, Kalenderzeilen je Principal, Share-Zeile UNKNOWN.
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
        throw new \RuntimeException('Erwartet: Termininhalte + 2 Kalender (anna) + Share-Zeile = 4 Zeilen, got ' . count($rows));
    }
    $termininhalte = $rows[0];
    if ($termininhalte->objectType() !== 'Calendar' || $termininhalte->objectName() !== 'Termininhalte' || $termininhalte->status() !== 'NEW') {
        throw new \RuntimeException('Termininhalte-Zeile falsch.');
    }
    $personal = $rows[1];
    if ($personal->objectName() !== 'Privater Kalender' || $personal->status() !== 'NEW' || $personal->source() !== 'OCP\Calendar\IManager::getCalendarsForPrincipal') {
        throw new \RuntimeException('Kalenderzeile (lesbar) falsch.');
    }
    if ($personal->cells() !== ['Betriebsrat' => '?', 'Datenschutzbeauftragte' => '?']) {
        throw new \RuntimeException('Gruppenzellen müssen ? bleiben (Shares nicht auslesbar).');
    }
    $team = $rows[2];
    if ($team->status() !== 'UNKNOWN') {
        throw new \RuntimeException('Kalender ohne READ-Bit muss UNKNOWN sein.');
    }
    $share = $rows[3];
    if ($share->objectType() !== 'CalendarShare' || $share->status() !== 'UNKNOWN' || $share->confidence() !== 'low') {
        throw new \RuntimeException('Share-Zeile muss UNKNOWN/low sein.');
    }
    if (!str_contains(implode(' ', $share->warnings()), 'Vollständigkeitsgrenze')) {
        throw new \RuntimeException('Share-Zeile muss die Vollständigkeitsgrenze als Warnung tragen.');
    }
    $status = $result->adapterStatus();
    if (($status[0]['app_id'] ?? '') !== 'calendar' || ($status[0]['status'] ?? '') !== 'PARTIAL') {
        throw new \RuntimeException('Adapterstatus muss calendar/PARTIAL sein.');
    }
    if ($result->warnings() === []) {
        throw new \RuntimeException('Vollständigkeitsgrenze muss als Adapter-Warnung gemeldet sein.');
    }

    // 3) Truncation: > 50 Kalender -> Warnung.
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
    $calendarRows = array_filter($result->rows(), static fn($row) => $row->objectType() === 'Calendar' && $row->objectName() !== 'Termininhalte');
    if (count($calendarRows) !== 50) {
        throw new \RuntimeException('Kalenderzeilen müssen auf 50 begrenzt werden, got ' . count($calendarRows));
    }
    if (!str_contains(implode(' ', $result->warnings()), '50')) {
        throw new \RuntimeException('Truncation-Warnung fehlt.');
    }

    echo 'FlzPermissionMatrix CalendarAdapter tests passed' . PHP_EOL;
}
