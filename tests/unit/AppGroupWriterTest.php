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
    }
}

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Service\AppGroupWriter;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class AgwAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string {
            return (string)($this->values[$appId . '/' . $key] ?? $default);
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void {
            $this->values[$appId . '/' . $key] = $value;
        }
    }

    final class AgwGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class AgwGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(private array $gids) {}
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new AgwGroup($gid), $this->gids));
        }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
    }

    function agwWriter(AgwAppConfig $appConfig, array $gids): AppGroupWriter {
        return new AppGroupWriter($appConfig, new AgwGroupManager($gids));
    }

    function agwAssertThrows(callable $fn, string $message): void {
        try {
            $fn();
        } catch (ConfigValidationException) {
            return;
        }
        fwrite(STDERR, "FAIL: {$message}" . PHP_EOL);
        exit(1);
    }

    // 1) supports nur für App-Nutzung mit app_id
    $writer = agwWriter(new AgwAppConfig(), ['IT']);
    assertSameValue(true, $writer->supports('App', 'Meine App', 'myapp'), 'App-Zeile mit app_id muss unterstützt werden.');
    assertSameValue(false, $writer->supports('Sharing', 'Share', 'myapp'), 'Andere Rechtequellen dürfen nicht unterstützt werden.');
    assertSameValue(false, $writer->supports('App', 'Meine App', ''), 'App-Zeile ohne app_id darf nicht unterstützt werden.');

    // 2) grant bei "yes" (alle) ist No-Op ohne Schreibzugriff
    $appConfig = new AgwAppConfig();
    $appConfig->values['myapp/enabled'] = 'yes';
    $writer = agwWriter($appConfig, ['IT', 'BR']);
    $result = $writer->grant('Meine App', 'myapp', 'IT');
    assertSameValue(['before' => 'yes', 'after' => 'yes'], $result, 'Grant bei "yes" ändert nichts.');
    assertSameValue('yes', $appConfig->values['myapp/enabled'], 'Grant bei "yes" darf nicht schreiben.');

    // 3) grant hängt Gruppe an bestehende Liste an
    $appConfig = new AgwAppConfig();
    $appConfig->values['myapp/enabled'] = '["BR"]';
    $writer = agwWriter($appConfig, ['IT', 'BR']);
    $result = $writer->grant('Meine App', 'myapp', 'IT');
    assertSameValue('["BR"]', $result['before'], 'Vorher-Wert muss die alte Liste sein.');
    assertSameValue('["BR","IT"]', $result['after'], 'Nachher-Wert muss die erweiterte Liste sein.');
    assertSameValue('["BR","IT"]', $appConfig->values['myapp/enabled'], 'AppConfig muss die neue Liste schreiben.');

    // 4) grant auf bereits vorhandene Gruppe ist No-Op
    $appConfig = new AgwAppConfig();
    $appConfig->values['myapp/enabled'] = '["BR"]';
    $writer = agwWriter($appConfig, ['IT', 'BR']);
    $result = $writer->grant('Meine App', 'myapp', 'BR');
    assertSameValue('["BR"]', $result['after'], 'Doppelter Grant ändert nichts.');

    // 5) revoke entfernt Gruppe aus der Liste
    $appConfig = new AgwAppConfig();
    $appConfig->values['myapp/enabled'] = '["BR","IT"]';
    $writer = agwWriter($appConfig, ['IT', 'BR']);
    $result = $writer->revoke('Meine App', 'myapp', 'IT');
    assertSameValue('["BR","IT"]', $result['before'], 'Vorher-Wert muss die alte Liste sein.');
    assertSameValue('["BR"]', $result['after'], 'Nachher-Wert muss die reduzierte Liste sein.');
    assertSameValue('["BR"]', $appConfig->values['myapp/enabled'], 'AppConfig muss die reduzierte Liste schreiben.');

    // 6) revoke bei "yes" löst auf alle bekannten Gruppen außer der entfernten auf
    $appConfig = new AgwAppConfig();
    $appConfig->values['myapp/enabled'] = 'yes';
    $writer = agwWriter($appConfig, ['IT', 'BR', 'Gäste']);
    $result = $writer->revoke('Meine App', 'myapp', 'IT');
    assertSameValue('yes', $result['before'], 'Vorher-Wert ist "yes".');
    assertSameValue('["BR","Gäste"]', $result['after'], 'Nachher enthält alle bekannten Gruppen außer IT.');

    // 7) revoke einer nicht enthaltenen Gruppe ist No-Op
    $appConfig = new AgwAppConfig();
    $appConfig->values['myapp/enabled'] = '["BR"]';
    $writer = agwWriter($appConfig, ['IT', 'BR']);
    $result = $writer->revoke('Meine App', 'myapp', 'IT');
    assertSameValue('["BR"]', $result['after'], 'Revoke nicht enthaltener Gruppe ändert nichts.');

    // 8) unbekannte Gruppe wird abgelehnt
    $appConfig = new AgwAppConfig();
    $writer = agwWriter($appConfig, ['IT']);
    agwAssertThrows(static fn() => $writer->grant('Meine App', 'myapp', 'Ghost'), 'Grant mit unbekannter Gruppe muss abgelehnt werden.');
    agwAssertThrows(static fn() => $writer->revoke('Meine App', 'myapp', ''), 'Leere Gruppe muss abgelehnt werden.');
}
