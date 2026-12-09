<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Adapter;

use OCA\FlzPermissionMatrix\Model\MatrixRow;
use OCA\FlzPermissionMatrix\Service\InventoryService;
use OCP\Calendar\ICalendar;
use OCP\Calendar\IManager as ICalendarManager;
use OCP\Constants;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Zweck: Read-only Projektion nativer Kalenderrechte auf Basis des oeffentlichen
 * OCP\Calendar\IManager-Vertrags (DP-06: native Calendar-Rechte ueber oeffentliche Vertraege).
 *
 * Vertrag:
 * - Auslesbar sind Kalender je Principal inklusive der Permissions-Bits des Principals
 *   (IManager::getCalendarsForPrincipal + ICalendar::getPermissions).
 * - Nicht ueber diesen Vertrag auslesbar: Gruppen-Freigaben (Shares) und Public Links
 *   von Kalendern sowie Termininhalte. Beides bleibt sichtbar als UNKNOWN /
 *   Datenschutzgrenze, statt erraten zu werden.
 * - Maximal MAX_CALENDAR_ROWS Kalenderzeilen; darueber wird die Vollstaendigkeitsgrenze
 *   als Warnung gemeldet.
 */
class CalendarAdapter implements PermissionAdapterInterface {
    private const MAX_CALENDAR_ROWS = 50;

    public function __construct(
        private InventoryService $inventory,
        private IUserManager $users,
        private ICalendarManager $calendarManager,
    ) {
    }

    public function supports(string $appId): bool {
        return $appId === 'calendar';
    }

    public function collect(): AdapterResult {
        if (!$this->inventory->isAppEnabled('calendar')) {
            return AdapterResult::empty();
        }

        $groups = $this->inventory->groups();
        $warnings = [];
        $rows = [];

        $boundaryWarning = 'Vollständigkeitsgrenze: OCP\Calendar\IManager liefert Kalender je Principal und die Permissions-Bits des Principals; Gruppen-Freigaben (Shares) und Public Links von Kalendern sind darüber nicht auslesbar und bleiben UNKNOWN. Termininhalte werden nicht exportiert.';
        $warnings[] = $boundaryWarning;

        $rows[] = new MatrixRow(
            'Calendar',
            'calendar',
            'Termininhalte',
            'Keine Termininhalte im Matrix-Export',
            'Datenschutzgrenze',
            'NEW',
            'adapter',
            'high',
            array_fill_keys($groups, 'n/a')
        );

        $calendarCount = 0;
        $truncated = false;
        $this->users->callForSeenUsers(function (IUser $user) use (&$calendarCount, &$truncated, &$rows, $groups): void {
            if ($calendarCount >= self::MAX_CALENDAR_ROWS) {
                $truncated = true;
                return;
            }
            $principal = 'principals/users/' . $user->getUID();
            try {
                $calendars = $this->calendarManager->getCalendarsForPrincipal($principal);
            } catch (\Throwable) {
                // Principal ohne auslesbare Kalender (z. B. deaktiviert): keine Zeile, kein Erraten.
                return;
            }
            foreach ($calendars as $calendar) {
                if ($calendarCount >= self::MAX_CALENDAR_ROWS) {
                    $truncated = true;
                    return;
                }
                $calendarCount++;
                $rows[] = $this->calendarRow($calendar, $principal, $groups);
            }
        });

        $rows[] = new MatrixRow(
            'CalendarShare',
            'calendar',
            'Kalender-Freigaben (Shares/Public Links)',
            'Share- und Public-Link-Rechte auf Kalender',
            'Teilen',
            'UNKNOWN',
            'OCP\Calendar\IManager (Vollständigkeitsgrenze)',
            'low',
            array_fill_keys($groups, '?'),
            [$boundaryWarning]
        );

        if ($truncated) {
            $warnings[] = sprintf('Mehr als %d Kalender vorhanden; die Matrix zeigt die ersten %d Kalenderzeilen.', self::MAX_CALENDAR_ROWS, self::MAX_CALENDAR_ROWS);
        }

        return new AdapterResult($rows, $warnings, [], [[
            'app_id' => 'calendar',
            'adapter' => self::class,
            'status' => 'PARTIAL',
            'confidence' => 'medium',
            'warnings' => $warnings,
        ]]);
    }

    /** @param string[] $groups */
    private function calendarRow(ICalendar $calendar, string $principal, array $groups): MatrixRow {
        $name = $calendar->getDisplayName() ?: $calendar->getUri();
        $readable = ($calendar->getPermissions() & Constants::PERMISSION_READ) === Constants::PERMISSION_READ;

        return new MatrixRow(
            'Calendar',
            'calendar',
            $name,
            'Kalender des Principals ' . $principal,
            'Lesen',
            $readable ? 'NEW' : 'UNKNOWN',
            'OCP\Calendar\IManager::getCalendarsForPrincipal',
            'medium',
            array_fill_keys($groups, '?'),
            ['Gruppen-Freigaben (Shares/Public Links) sind über IManager nicht auslesbar; Zellen bleiben ?.']
        );
    }

    public function getConfidence(): string {
        return 'medium';
    }

    public function getWarnings(): array {
        return [];
    }
}
