<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Adapter;

use OCA\FlzPermissionMatrix\Model\MatrixRow;
use OCA\FlzPermissionMatrix\Service\InventoryService;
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
 * - Nicht ueber diesen Vertrag auslesbar: welche Gruppen/Nutzer auf fremde Kalender
 *   zugreifen (Shares/Public Links). Das bleibt als UNKNOWN mit ?-Zellen sichtbar,
 *   statt erraten zu werden. Termininhalte sind keine Berechtigung und werden nicht
 *   als Zeile exportiert (Datenschutzgrenze bleibt als Warnung).
 * - Alle persönlichen Kalender werden je Recht (lesen/bearbeiten/teilen) zu einer
 *   Zeile zusammengefasst, weil diese Rechte selbstbezogen je Principal und keine
 *   Gruppenrechte sind.
 */
class CalendarAdapter implements PermissionAdapterInterface {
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

        // Alle persönlichen Kalender werden je Recht zu einer Zeile zusammengefasst:
        // lesen/bearbeiten/teilen des eigenen Kalenders ist selbstbezogen (jeder Principal
        // unter principals/users/<uid>), kein Gruppenrecht — die Zellen bleiben "-".
        // Termininhalte sind keine Berechtigung und erscheinen nicht als Zeile; der
        // Datenschutzhinweis bleibt als Adapter-Warnung erhalten.
        $confirmed = ['read' => false, 'write' => false, 'share' => false];
        $this->users->callForSeenUsers(function (IUser $user) use (&$confirmed): void {
            $principal = 'principals/users/' . $user->getUID();
            try {
                $calendars = $this->calendarManager->getCalendarsForPrincipal($principal);
            } catch (\Throwable) {
                // Principal ohne auslesbare Kalender (z. B. deaktiviert): nicht mitzaehlen, kein Erraten.
                return;
            }
            foreach ($calendars as $calendar) {
                $perms = $calendar->getPermissions();
                if (($perms & Constants::PERMISSION_READ) === Constants::PERMISSION_READ) {
                    $confirmed['read'] = true;
                }
                if (($perms & (Constants::PERMISSION_UPDATE | Constants::PERMISSION_DELETE)) !== 0) {
                    $confirmed['write'] = true;
                }
                if (($perms & Constants::PERMISSION_SHARE) === Constants::PERMISSION_SHARE) {
                    $confirmed['share'] = true;
                }
            }
        });

        $source = 'OCP\Calendar\IManager::getCalendarsForPrincipal';
        $ownRows = [
            [
                'Eigenen Kalender lesen',
                'Eigenen Kalender lesen: jeder Nutzer liest seine Kalender als Principal principals/users/<uid>. Selbstbezogen, kein Gruppenrecht.',
                $confirmed['read'],
            ],
            [
                'Eigenen Kalender bearbeiten',
                'Termine im eigenen Kalender anlegen, ändern und löschen. Selbstbezogen, kein Gruppenrecht.',
                $confirmed['write'],
            ],
            [
                'Eigenen Kalender teilen',
                'Eigenen Kalender an Gruppen, Nutzer oder per Public Link freigeben. Das SHARE-Bit ist pro Principal und Kalender in der Kalender-ACL vergeben (Eigentümer auf ihren eigenen Kalendern, andere nur bei expliziter Freigabe). Selbstbezogen, kein Gruppenrecht.',
                $confirmed['share'],
            ],
        ];
        foreach ($ownRows as [$permission, $detail, $ok]) {
            $rows[] = new MatrixRow(
                'Calendar',
                'calendar',
                'Persönlicher Kalender',
                $detail,
                $permission,
                $ok ? 'NEW' : 'UNKNOWN',
                $source,
                $ok ? 'high' : 'low',
                array_fill_keys($groups, '-')
            );
        }

        // Wer auf fremde (geteilte) Kalender zugreifen darf, ist share-basiert und über
        // den öffentlichen Vertrag nicht auslesbar — die Gruppenfelder bleiben ehrlich ?.
        $rows[] = new MatrixRow(
            'CalendarShare',
            'calendar',
            'Geteilte (fremde) Kalender',
            'Zugriff auf geteilte fremde Kalender und deren Gruppen-Freigaben (Shares/Public Links) ist über den öffentlichen Vertrag nicht auslesbar; die Gruppenfelder bleiben daher ?.',
            'Fremde Kalender lesen/schreiben',
            'UNKNOWN',
            'OCP\Calendar\IManager (Vollständigkeitsgrenze)',
            'low',
            array_fill_keys($groups, '?'),
            [$boundaryWarning]
        );

        return new AdapterResult($rows, $warnings, [], [[
            'app_id' => 'calendar',
            'adapter' => self::class,
            'status' => 'PARTIAL',
            'confidence' => 'medium',
            'warnings' => $warnings,
        ]]);
    }


    public function getConfidence(): string {
        return 'medium';
    }

    public function getWarnings(): array {
        return [];
    }
}
