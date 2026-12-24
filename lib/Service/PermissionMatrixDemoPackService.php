<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
use OCP\IAppConfig;

/**
 * Zweck: Stellt den synthetischen Demo-Content der Berechtigungsmatrix bereit — die
 * Demo-Rollengruppen BR-Vorsitzende und BR-Mitglieder mit zwei Demokonten, die in der read-only Matrix als
 * Gruppe samt Mitgliedern sichtbar werden.
 * Vertrag: Demo-Content-Vertrag V1 (DC-01). install()/cleanup() wirken ausschliesslich
 * auf die über die gemeinsame Suite-Demokonto-Registry registrierten Demokonten und
 * Demo-Gruppen dieses Packs; setActive() setzt nur den app-eigenen AppConfig-Status.
 * DP-10: Das Pack schreibt bewusst keine Matrixzellen, Snapshots oder Adminfreigaben —
 * die schreibende Matrix-Oberflaeche ist ein eigener freigegebener Task. Fremde Konten
 * und read-only LDAP-Gruppen werden vom Provisioning-Preflight vor jeder Änderung
 * abgewiesen; cleanup() ist idempotent und fasst Fremddaten nie an.
 */
final class PermissionMatrixDemoPackService implements DemoContentPackInterface {
    public const PACK_ID = 'flz_permission_matrix-demo';
    // Reale Rollengruppen statt Demo-Gruppe, damit sie produktiv weiterverwendet werden.
    public const DEMO_GROUP_REVIEWER = 'BR-Vorsitzende';
    public const DEMO_GROUP_VIEWER = 'BR-Mitglieder';
    private const ACTIVE_KEY = 'demo_content_active';

    public function __construct(
        private DemoAccountProvisioningService $accounts,
        private IAppConfig $config,
    ) {}

    public function packId(): string {
        return self::PACK_ID;
    }

    /** @return list<array{uid:string,displayName:string,groups:list<string>}> */
    private static function fixtures(): array {
        return [
            [
                'uid' => 'flz-demo-matrix-reviewer',
                'displayName' => 'Demo-Prüfer Berechtigungsmatrix',
                'groups' => [self::DEMO_GROUP_REVIEWER],
            ],
            [
                'uid' => 'flz-demo-matrix-viewer',
                'displayName' => 'Demo-Betrachter Berechtigungsmatrix',
                'groups' => [self::DEMO_GROUP_VIEWER],
            ],
        ];
    }

    /** @return array{packId:string,accounts:array,groups:list<string>} */
    public function install(): array {
        $accounts = $this->accounts->provision(self::PACK_ID, self::fixtures());
        $this->setActive(true);
        return ['packId' => self::PACK_ID, 'accounts' => $accounts, 'groups' => [self::DEMO_GROUP_REVIEWER, self::DEMO_GROUP_VIEWER]];
    }

    /**
     * Entfernt die registrierten Demokonten und die Demo-Gruppe des Packs vollständig.
     * Idempotent; Fremddaten werden weder hier noch im Provisioning-Service angefasst.
     *
     * @return array{packId:string,deletedUsers:int,deletedGroups:int,keptGroups:list<string>}
     */
    public function cleanup(): array {
        $accounts = $this->accounts->cleanup(self::PACK_ID);
        $this->setActive(false);
        return ['packId' => self::PACK_ID] + $accounts;
    }

    public function isActive(): bool {
        return $this->config->getValueBool(Application::APP_ID, self::ACTIVE_KEY, false);
    }

    public function setActive(bool $active): void {
        $this->config->setValueBool(Application::APP_ID, self::ACTIVE_KEY, $active);
    }
}
