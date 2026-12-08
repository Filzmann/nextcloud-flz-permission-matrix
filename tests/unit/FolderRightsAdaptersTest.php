<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPermissionMatrix\Adapter\ExternalStorageAdapter;
    use OCA\FlzPermissionMatrix\Adapter\FilesAccessControlAdapter;
    use OCA\FlzPermissionMatrix\Service\InventoryService;

    class FolderRightsFakeInventory extends InventoryService {
        public function __construct(private array $enabledApps) {}
        public function groups(): array { return ['Betriebsrat', 'IKT-Ausschuss']; }
        public function isAppEnabled(string $appId): bool { return in_array($appId, $this->enabledApps, true); }
    }

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); }
    };

    // Deaktiviert: beide Adapter liefern leer (kein Anspruch ohne App).
    $off = new FolderRightsFakeInventory([]);
    $assert(FilesAccessControlAdapter::class && (new FilesAccessControlAdapter($off))->collect()->rows() === [], 'files_accesscontrol deaktiviert -> leer');
    $assert((new ExternalStorageAdapter($off))->collect()->rows() === [], 'files_external deaktiviert -> leer');

    // Aktiviert: fail-closed UNKNOWN mit Warning, keine Rechte behauptet.
    $on = new FolderRightsFakeInventory(['files_accesscontrol', 'files_external']);
    $acl = (new FilesAccessControlAdapter($on))->collect();
    $rows = $acl->rows();
    $assert(count($rows) === 1, 'files_accesscontrol genau eine Zeile');
    $assert($rows[0]->status() === 'UNKNOWN', 'files_accesscontrol UNKNOWN');
    $assert($rows[0]->confidence() === 'low', 'files_accesscontrol confidence low');
    $assert($acl->warnings() !== [], 'files_accesscontrol Warning sichtbar');
    $assert($rows[0]->cells() === array_fill_keys(['Betriebsrat', 'IKT-Ausschuss'], '?'), 'Gruppen nur ?');
    $meta = $acl->adapterStatus();
    $assert(($meta[0]['status'] ?? null) === 'PARTIAL', 'files_accesscontrol PARTIAL');

    $ext = (new ExternalStorageAdapter($on))->collect();
    $rows = $ext->rows();
    $assert(count($rows) === 1, 'files_external genau eine Zeile');
    $assert($rows[0]->status() === 'UNKNOWN', 'files_external UNKNOWN (kein OCP-Vertrag NC 33-35)');
    $assert($ext->warnings() !== [], 'files_external Warning sichtbar');
    $assert($rows[0]->appId() === 'files_external', 'Externe Speicher appId');

    // supports()
    $assert((new ExternalStorageAdapter($on))->supports('files_external'), 'supports files_external');
    $assert(!(new ExternalStorageAdapter($on))->supports('files_accesscontrol'), 'kein supports files_accesscontrol');
    $assert((new FilesAccessControlAdapter($on))->supports('files_accesscontrol'), 'supports files_accesscontrol');

    echo "Folder rights adapters (fail-closed UNKNOWN) tests passed\n";
}
