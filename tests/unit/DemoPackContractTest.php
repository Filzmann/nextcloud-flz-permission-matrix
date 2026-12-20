<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IAppConfig::class)) {
        interface IAppConfig {
            public function getValueString(string $app, string $key, string $default = '', bool $lazy = false): string;
            public function setValueString(string $app, string $key, string $value, bool $lazy = false): void;
            public function deleteKey(string $app, string $key): void;
            public function getValueBool(string $app, string $key, bool $default = false, bool $lazy = false): bool;
            public function setValueBool(string $app, string $key, bool $value, bool $lazy = false): void;
        }
    }
    if (!interface_exists(IUser::class)) {
        interface IUser {
            public function getUID(): string;
            public function getBackendClassName(): string;
            public function canChangePassword(): bool;
            public function canChangeDisplayName(): bool;
            public function setPassword(string $password): bool;
            public function setDisplayName(string $displayName): void;
            public function delete(): bool;
        }
    }
    if (!interface_exists(IUserManager::class)) {
        interface IUserManager {
            public function get(string $userId): ?IUser;
            public function createUser(string $uid, string $password): ?IUser;
        }
    }
    if (!interface_exists(IGroup::class)) {
        interface IGroup {
            public function getGID(): string;
            public function canAddUser(): bool;
            public function canRemoveUser(): bool;
            public function addUser(IUser $user): void;
            public function removeUser(IUser $user): void;
            public function inGroup(IUser $user): bool;
            public function getUsers(): array;
            public function delete(): bool;
        }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager {
            public function get(string $gid): ?IGroup;
            public function createGroup(string $gid): ?IGroup;
        }
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Service\PermissionMatrixDemoPackService;
    use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;

    final class DemoPackTestAppConfig implements IAppConfig {
        /** @var array<string, array<string, mixed>> */
        public array $values = [];
        public function getValueString(string $app, string $key, string $default = '', bool $lazy = false): string {
            return (string)($this->values[$app][$key] ?? $default);
        }
        public function setValueString(string $app, string $key, string $value, bool $lazy = false): void {
            $this->values[$app][$key] = $value;
        }
        public function deleteKey(string $app, string $key): void {
            unset($this->values[$app][$key]);
        }
        public function getValueBool(string $app, string $key, bool $default = false, bool $lazy = false): bool {
            return (bool)($this->values[$app][$key] ?? $default);
        }
        public function setValueBool(string $app, string $key, bool $value, bool $lazy = false): void {
            $this->values[$app][$key] = $value;
        }
    }

    final class DemoPackTestUser implements IUser {
        public bool $deleted = false;
        public function __construct(public string $uid) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): string { return 'Database'; }
        public function canChangePassword(): bool { return true; }
        public function canChangeDisplayName(): bool { return true; }
        public function setPassword(string $password): bool { return true; }
        public function setDisplayName(string $displayName): void {}
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class DemoPackTestUserManager implements IUserManager {
        /** @var array<string, DemoPackTestUser> */
        public array $users = [];
        public function get(string $userId): ?IUser {
            $user = $this->users[$userId] ?? null;
            return $user === null || $user->deleted ? null : $user;
        }
        public function createUser(string $uid, string $password): ?IUser {
            $user = new DemoPackTestUser($uid);
            $this->users[$uid] = $user;
            return $user;
        }
    }

    final class DemoPackTestGroup implements IGroup {
        /** @var array<string, IUser> */
        public array $members = [];
        public bool $deleted = false;
        public function __construct(public string $gid) {}
        public function getGID(): string { return $this->gid; }
        public function canAddUser(): bool { return true; }
        public function canRemoveUser(): bool { return true; }
        public function addUser(IUser $user): void { $this->members[$user->getUID()] = $user; }
        public function removeUser(IUser $user): void { unset($this->members[$user->getUID()]); }
        public function inGroup(IUser $user): bool { return isset($this->members[$user->getUID()]); }
        public function getUsers(): array { return array_values($this->members); }
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class DemoPackTestGroupManager implements IGroupManager {
        /** @var array<string, DemoPackTestGroup> */
        public array $groups = [];
        public function get(string $gid): ?IGroup {
            $group = $this->groups[$gid] ?? null;
            return $group === null || $group->deleted ? null : $group;
        }
        public function createGroup(string $gid): ?IGroup {
            $group = new DemoPackTestGroup($gid);
            $this->groups[$gid] = $group;
            return $group;
        }
    }

    $config = new DemoPackTestAppConfig();
    $users = new DemoPackTestUserManager();
    $groups = new DemoPackTestGroupManager();
    // Fremde Daten, die der Demo-Pack niemals anrühren darf.
    $foreignUser = $users->createUser('real-user', 'secret');
    $foreignGroup = $groups->createGroup('fremde-gruppe');
    $foreignGroup->addUser($foreignUser);

    $pack = new PermissionMatrixDemoPackService(
        new DemoAccountProvisioningService($users, $groups, $config),
        $config,
    );

    if (!$pack instanceof DemoContentPackInterface) {
        throw new RuntimeException('PermissionMatrixDemoPackService muss den gemeinsamen Demo-Content-Vertrag V1 implementieren.');
    }
    if ($pack->packId() !== 'flz_permission_matrix-demo') {
        throw new RuntimeException('Die Pack-ID muss stabil "flz_permission_matrix-demo" sein.');
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Ohne Installation darf der Demo-Content nicht aktiv gemeldet werden.');
    }

    $pack->setActive(true);
    if (!$pack->isActive() || $config->getValueBool('flz_permission_matrix', 'demo_content_active', false) !== true) {
        throw new RuntimeException('setActive(true) muss den app-eigenen AppConfig-Status setzen.');
    }
    $pack->setActive(false);
    if ($pack->isActive()) {
        throw new RuntimeException('setActive(false) muss den app-eigenen AppConfig-Status zuruecksetzen.');
    }

    $installed = $pack->install();
    foreach (['flz-demo-matrix-reviewer', 'flz-demo-matrix-viewer'] as $uid) {
        if ($users->get($uid) === null) {
            throw new RuntimeException("Demokonto {$uid} fehlt nach der Installation.");
        }
    }
    $demoGroup = $groups->get('flz-demo-matrix');
    if ($demoGroup === null) {
        throw new RuntimeException('Die Demo-Gruppe flz-demo-matrix fehlt nach der Installation.');
    }
    foreach (['flz-demo-matrix-reviewer', 'flz-demo-matrix-viewer'] as $uid) {
        if (!$demoGroup->inGroup($users->get($uid))) {
            throw new RuntimeException("Demokonto {$uid} ist nicht Mitglied der Demo-Gruppe flz-demo-matrix.");
        }
    }
    if (($installed['groups'] ?? []) !== ['flz-demo-matrix']) {
        throw new RuntimeException('install() muss die Demo-Gruppe als app-eigenen Demo-Content melden.');
    }
    if (!$pack->isActive()) {
        throw new RuntimeException('Nach install() muss der Demo-Content aktiv gemeldet werden.');
    }

    // Erneute Installation ist idempotent (Konten werden wiederverwendet, nicht dupliziert).
    $reinstalled = $pack->install();
    if (($reinstalled['accounts']['createdUsers'] ?? 1) !== 0 || ($reinstalled['accounts']['reusedUsers'] ?? 0) !== 2) {
        throw new RuntimeException('Eine wiederholte install() muss bestehende Demokonten wiederverwenden.');
    }

    $cleaned = $pack->cleanup();
    if (($cleaned['deletedUsers'] ?? 0) !== 2 || ($cleaned['deletedGroups'] ?? 0) !== 1) {
        throw new RuntimeException('cleanup() muss beide Demokonten und die Demo-Gruppe entfernen.');
    }
    foreach (['flz-demo-matrix-reviewer', 'flz-demo-matrix-viewer'] as $uid) {
        if ($users->get($uid) !== null) {
            throw new RuntimeException("Demokonto {$uid} wurde nicht entfernt.");
        }
    }
    if ($groups->get('flz-demo-matrix') !== null) {
        throw new RuntimeException('Die Demo-Gruppe flz-demo-matrix wurde nicht entfernt.');
    }
    if ($users->get('real-user') === null || $foreignUser->deleted) {
        throw new RuntimeException('Fremde Konten duerfen durch das Cleanup niemals entfernt werden.');
    }
    if ($groups->get('fremde-gruppe') === null || $foreignGroup->deleted || !$foreignGroup->inGroup($foreignUser)) {
        throw new RuntimeException('Fremde Gruppen duerfen durch das Cleanup niemals entfernt oder geleert werden.');
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Nach cleanup() darf der Demo-Content nicht mehr aktiv gemeldet werden.');
    }

    $again = $pack->cleanup();
    if (($again['deletedUsers'] ?? 1) !== 0 || ($again['deletedGroups'] ?? 1) !== 0) {
        throw new RuntimeException('Ein wiederholtes cleanup() muss idempotent sein und nichts weiter entfernen.');
    }
    if ($users->get('real-user') === null || $groups->get('fremde-gruppe') === null) {
        throw new RuntimeException('Auch das idempotente Cleanup darf Fremddaten nicht beruehren.');
    }

    echo 'PermissionMatrix demo pack contract tests passed' . PHP_EOL;
}
