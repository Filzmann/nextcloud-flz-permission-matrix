<?php

declare(strict_types=1);

namespace OCP {
    interface IAppConfig {
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
    }

    interface IGroup {
        public function getGID(): string;
    }

    interface IGroupManager {
        public function search(string $search, ?int $limit = null, ?int $offset = null): array;
        public function groupExists(string $gid): bool;
        public function isAdmin(string $uid): bool;
        public function isInGroup(string $uid, string $groupId): bool;
    }

    interface IUser {
        public function getUID(): string;
    }

    interface IUserSession {
        public function getUser(): ?IUser;
    }

    interface IDBConnection {
        public function beginTransaction(): void;
        public function commit(): void;
        public function rollBack(): void;
    }

}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Db\RightChangeMapper;
    use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
    use OCA\FlzPermissionMatrix\Exception\AccessDeniedException;
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Model\MatrixRow;
    use OCA\FlzPermissionMatrix\Model\Snapshot;
    use OCA\FlzPermissionMatrix\Service\AccessService;
    use OCA\FlzPermissionMatrix\Service\AuditLogService;
    use OCA\FlzPermissionMatrix\Service\BrMembershipService;
    use OCA\FlzPermissionMatrix\Service\ConfigService;
    use OCA\FlzPermissionMatrix\Service\RightChangeService;
    use OCA\FlzPermissionMatrix\Service\RightWriterRegistry;
    use OCA\FlzPermissionMatrix\Service\AppGroupWriter;
    use OCA\FlzPermissionMatrix\Service\RowApprovalService;
    use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserSession;

    final class RaAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string {
            return (string)($this->values[$appId . '/' . $key] ?? $default);
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void {
            $this->values[$appId . '/' . $key] = $value;
        }
    }

    final class RaGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class RaGroups implements IGroupManager {
        /** @param array<string, list<string>> $memberships uid => groupIds */
        public function __construct(private array $memberships) {}
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            $all = [];
            foreach ($this->memberships as $groups) {
                foreach ($groups as $g) { $all[$g] = true; }
            }
            return array_values(array_map(static fn(string $gid): IGroup => new RaGroup($gid), array_keys($all)));
        }
        public function groupExists(string $gid): bool {
            foreach ($this->memberships as $groups) {
                if (in_array($gid, $groups, true)) { return true; }
            }
            return false;
        }
        public function isAdmin(string $uid): bool { return false; }
        public function isInGroup(string $uid, string $groupId): bool {
            return in_array($groupId, $this->memberships[$uid] ?? [], true);
        }
    }

    final class RaUser implements IUser {
        public function __construct(private string $uid) {}
        public function getUID(): string { return $this->uid; }
    }

    final class RaSession implements IUserSession {
        public function __construct(private ?IUser $user) {}
        public function getUser(): ?IUser { return $this->user; }
    }

    final class RaBrMembership extends BrMembershipService {
        public function __construct(private ?string $memberGroupId) {}
        public function memberGroupId(): ?string { return $this->memberGroupId; }
    }

    final class RaSnapshotMapper extends SnapshotMapper {
        public function __construct(private ?Snapshot $snapshot) {}
        public function latest(): ?Snapshot { return $this->snapshot; }
    }

    final class RaAuditLog extends AuditLogService {
        /** @var list<array> */
        public array $records = [];
        public function __construct() {}
        public function record(string $action, bool $exportGenerated = false, ?string $snapshotId = null, array $details = []): void {
            $this->records[] = ['action' => $action, 'snapshot' => $snapshotId, 'details' => $details];
        }
    }

    final class RaChangeMapper extends RightChangeMapper {
        /** @var list<array> */
        public array $records = [];
        public function __construct() {}
        public function insert(array $change): void { $this->records[] = $change; }
        public function listBetween(?string $from, ?string $to): array { return $this->records; }
    }

    function raRow(string $objectType, string $appId, string $object, string $status = 'NOT_APPROVED'): MatrixRow {
        return new MatrixRow($objectType, $appId, $object, '', 'use', $status, 'adapter', 'high', []);
    }

    function raSnapshot(array $rows): Snapshot {
        return new Snapshot('snap-1', '2026-12-29 10:00:00', '34.0.6', ['BR', 'IT'], [], $rows);
    }

    function raService(RaAppConfig $config, ?Snapshot $snapshot, RaAuditLog $audit): RowApprovalService {
        return new RowApprovalService(new ConfigService($config), new RaSnapshotMapper($snapshot), $audit);
    }

    function ok(bool $cond, string $message): void {
        if (!$cond) {
            fwrite(STDERR, "FAIL: {$message}" . PHP_EOL);
            exit(1);
        }
    }

    // --- 1) Persistenz: setApproval speichert row_key, reset entfernt wieder ---
    $config = new RaAppConfig();
    $row = raRow('App', 'myapp', 'Meine App');
    $audit = new RaAuditLog();
    $service = raService($config, raSnapshot([$row]), $audit);

    ok($service->approvedRowKeys() === [], 'Initial sind keine Zeilen freigegeben.');
    $result = $service->setApproval($row->key(), true, 'br-user');
    ok($result['approved'] === true, 'setApproval liefert approved=true.');
    ok(in_array($row->key(), $service->approvedRowKeys(), true), 'Zeile ist nach setApproval freigegeben persistiert.');
    ok(count($audit->records) === 1 && $audit->records[0]['action'] === 'row.approval', 'Freigabe wird auditiert.');
    ok(($audit->records[0]['details']['row_key'] ?? null) === $row->key(), 'Audit-Details enthalten die row_key.');
    ok(($audit->records[0]['details']['approved'] ?? null) === true, 'Audit-Details enthalten das approved-Flag.');

    $service->setApproval($row->key(), false, 'br-user');
    ok($service->approvedRowKeys() === [], 'setApproval(false) entfernt die Freigabe wieder.');

    // unbekannte Zeile wird abgelehnt, nichts persistiert
    $thrown = false;
    try {
        $service->setApproval('unbekannt:zeile', true, 'br-user');
    } catch (ConfigValidationException $e) {
        $thrown = true;
    }
    ok($thrown, 'Unbekannte Matrixzeile wird mit ConfigValidationException abgelehnt.');
    ok($service->approvedRowKeys() === [], 'Bei unbekannter Zeile bleibt die Persistenz leer.');

    // --- 2) applyApprovals: freigegebene Zeile wird APPROVED, UNKNOWN/UNSUPPORTED bleiben ---
    $approvedRow = raRow('App', 'myapp', 'Meine App', 'NOT_APPROVED');
    $unknownRow = raRow('Sharing', 'files_sharing', 'Freigabe', 'UNKNOWN');
    $service->setApproval($approvedRow->key(), true, 'br-user');
    $out = $service->applyApprovals([$approvedRow, $unknownRow]);
    ok($out[0]->status() === 'APPROVED', 'Freigegebene Zeile erhält Status APPROVED.');
    ok($out[1]->status() === 'UNKNOWN', 'UNKNOWN bleibt UNKNOWN (keine Fehlinterpretation als Rechteausweitung).');

    // --- 3) DPO-Rechteänderung setzt die Freigabe der betroffenen Zeile zurück ---
    $config2 = new RaAppConfig();
    $audit2 = new RaAuditLog();
    $row2 = raRow('App', 'myapp', 'Meine App');
    $snap2 = raSnapshot([$row2]);
    $approvals = raService($config2, $snap2, $audit2);
    $approvals->setApproval($row2->key(), true, 'br-user');
    ok(in_array($row2->key(), $approvals->approvedRowKeys(), true), 'Vor der DPO-Änderung ist die Zeile freigegeben.');

    final class RaDb implements \OCP\IDBConnection {
        public function beginTransaction(): void {}
        public function commit(): void {}
        public function rollBack(): void {}
    }

    $changes = new RaChangeMapper();
    $registry = new RightWriterRegistry([new AppGroupWriter($config2, new RaGroups(['br-user' => ['BR'], 'dpo' => ['Datenschutzbeauftragte', 'IT']]))]);
    $rightChanges = new RightChangeService(new RaSnapshotMapper($snap2), $registry, $changes, new RaDb(), $approvals);
    $rightChanges->apply($row2->key(), 'IT', RightChangeService::ACTION_GRANT, 'dpo');
    ok(!in_array($row2->key(), $approvals->approvedRowKeys(), true), 'Nach DPO-Rechteänderung (grant) ist die Freigabe der Zeile zurückgesetzt.');

    // --- 4) AccessService: nur BR-Mitglieder dürfen freigeben ---
    $groups = new RaGroups([
        'br-user' => ['Betriebsrat'],
        'dpo-user' => ['Datenschutzbeauftragte'],
        'random' => [],
    ]);
    $mkAccess = static fn(?string $uid): AccessService => new AccessService(
        new RaSession($uid === null ? null : new RaUser($uid)),
        $groups,
        new RaBrMembership('Betriebsrat'),
        new class implements TemporaryAdminAccessChecker {
            public function hasActiveGrant(string $uid): bool { return false; }
        }
    );
    ok($mkAccess('br-user')->canApproveCurrentUser(), 'BR-Mitglied darf Freigabe schalten.');
    ok(!$mkAccess('dpo-user')->canApproveCurrentUser(), 'Reiner DPO (kein BR-Mitglied) darf nicht freigeben — DPO-Änderungen setzen nur zurück.');
    ok(!$mkAccess('random')->canApproveCurrentUser(), 'Zufälliger Nutzer darf nicht freigeben.');
    ok(!$mkAccess(null)->canApproveCurrentUser(), 'Anonym darf nicht freigeben.');
    $denied = false;
    try {
        $mkAccess('random')->assertCanApprove();
    } catch (AccessDeniedException $e) {
        $denied = true;
    }
    ok($denied, 'assertCanApprove wirft AccessDeniedException für Nicht-BR.');

    // --- 5) changesSinceApprovals: nur Änderungen nach der letzten Freigabe; ohne Freigabe alle ---
    $config3 = new RaAppConfig();
    $row3 = raRow('App', 'myapp', 'Meine App');
    $svc3 = raService($config3, raSnapshot([$row3]), new RaAuditLog());
    $svc3->setApproval($row3->key(), true, 'br-user');
    $times = $svc3->approvedRowTimes();
    ok(isset($times[$row3->key()]), 'Freigabe-Zeitstempel wird persistiert (approved_row_times).');
    $approvedAt = $times[$row3->key()];
    $changes = [
        ['row_key' => $row3->key(), 'created_at' => '2020-01-01 00:00:00', 'action' => 'grant'],
        ['row_key' => $row3->key(), 'created_at' => date('Y-m-d H:i:s', strtotime('+1 hour', strtotime($approvedAt))), 'action' => 'revoke'],
        ['row_key' => str_repeat('a', 40), 'created_at' => '2030-01-01 00:00:00', 'action' => 'grant'],
    ];
    $filtered = $svc3->changesSinceApprovals($changes);
    ok(count($filtered[$row3->key()] ?? []) === 1, 'Nur die Änderung nach der letzten Freigabe bleibt übrig.');
    ok(($filtered[$row3->key()][0]['action'] ?? '') === 'revoke', 'Die neuere Änderung (revoke) ist die sichtbare.');
    ok(($filtered[str_repeat('a', 40)][0]['action'] ?? '') === 'grant', 'Änderungen anderer Zeilen bleiben unter deren eigener row_key gruppiert.');

    $svc4 = raService(new RaAppConfig(), raSnapshot([$row3]), new RaAuditLog());
    $f4 = $svc4->changesSinceApprovals($changes);
    ok(count($f4[$row3->key()] ?? []) === 2, 'Ohne Freigabe gelten alle Änderungen der Zeile.');

    echo "RowApprovalServiceTest passed" . PHP_EOL;
}
