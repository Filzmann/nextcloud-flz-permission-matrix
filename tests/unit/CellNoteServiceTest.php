<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\AppInfo {
    final class Application { public const APP_ID = 'flz_permission_matrix'; }
}

namespace {
    use OCA\FlzPermissionMatrix\Db\CellNoteMapper;
    use OCA\FlzPermissionMatrix\Exception\ConfigValidationException;
    use OCA\FlzPermissionMatrix\Service\CellNoteService;

    final class CellNoteFakeMapper extends CellNoteMapper {
        /** @var array<string,array{note:string,updated_by:string,updated_at:string}> */
        public array $rows = [];
        public function __construct() {}
        public function findByRowKey(string $rowKey): ?array { return $this->rows[$rowKey] ?? null; }
        public function upsert(string $rowKey, string $note, string $userId): void {
            $this->rows[$rowKey] = ['note' => $note, 'updated_by' => $userId, 'updated_at' => '2026-12-28T12:00:00+00:00'];
        }
        public function deleteByRowKey(string $rowKey): bool {
            if (!isset($this->rows[$rowKey])) return false;
            unset($this->rows[$rowKey]);
            return true;
        }
        /** @return array<string,array{note:string,updated_by:string,updated_at:string}> */
        public function all(): array { return $this->rows; }
    }

    function cellNoteService(CellNoteFakeMapper $mapper): CellNoteService {
        return new CellNoteService($mapper);
    }

    function cellNoteAssertThrows(callable $fn, string $message): void {
        try {
            $fn();
        } catch (ConfigValidationException) {
            return;
        }
        fwrite(STDERR, "FAIL: {$message} — erwartete ConfigValidationException wurde nicht geworfen." . PHP_EOL);
        exit(1);
    }

    $mapper = new CellNoteFakeMapper();
    $service = cellNoteService($mapper);

    // 1) Leere Ausgangsmenge
    assertSameValue([], $service->all(), 'Ohne Notizen ist die Menge leer.');

    // 2) Set legt Notiz an, all() liefert sie
    $service->set('29ccc48b2a879d0c97e7132401c773e1befc64cc', 'Bitte prüfen.', 'dpo-1');
    $all = $service->all();
    assertSameValue('Bitte prüfen.', $all['29ccc48b2a879d0c97e7132401c773e1befc64cc']['note'], 'Gespeicherte Notiz muss ausgelesen werden.');
    assertSameValue('dpo-1', $all['29ccc48b2a879d0c97e7132401c773e1befc64cc']['updated_by'], 'Aktualisiert von muss gespeichert werden.');

    // 3) Überschreiben aktualisiert Altwert
    $service->set('29ccc48b2a879d0c97e7132401c773e1befc64cc', 'Neu bewertet.', 'dpo-2');
    assertSameValue('Neu bewertet.', $service->all()['29ccc48b2a879d0c97e7132401c773e1befc64cc']['note'], 'Überschreiben muss den neuen Wert liefern.');

    // 4) Leerer Text löscht die Notiz (idempotent)
    $service->set('29ccc48b2a879d0c97e7132401c773e1befc64cc', '', 'dpo-2');
    assertSameValue([], $service->all(), 'Leerer Text muss die Notiz entfernen.');
    $service->set('29ccc48b2a879d0c97e7132401c773e1befc64cc', '', 'dpo-2');
    assertSameValue([], $service->all(), 'Erneutes Löschen ist idempotent.');

    // 5) Ungültiger row_key wird abgelehnt
    cellNoteAssertThrows(static fn() => $service->set('../etc', 'x', 'dpo'), 'Ungültiger row_key muss abgelehnt werden.');
    cellNoteAssertThrows(static fn() => $service->set('', 'x', 'dpo'), 'Leerer row_key muss abgelehnt werden.');

    // 6) Zu lange Notiz wird abgelehnt
    cellNoteAssertThrows(static fn() => $service->set('29ccc48b2a879d0c97e7132401c773e1befc64cc', str_repeat('x', 2001), 'dpo'), 'Notiz über 2000 Zeichen muss abgelehnt werden.');

    // 7) delete entfernt vorhandene Notiz, meldet false bei fehlender
    $service->set('bd9391c91dbd79ec14afeb5b851fac0fbabb81fe', 'tmp', 'dpo');
    assertSameValue(true, $service->delete('bd9391c91dbd79ec14afeb5b851fac0fbabb81fe'), 'Löschen vorhandener Notiz liefert true.');
    assertSameValue(false, $service->delete('bd9391c91dbd79ec14afeb5b851fac0fbabb81fe'), 'Löschen fehlender Notiz liefert false.');
    cellNoteAssertThrows(static fn() => $service->delete('bad key'), 'Löschen mit ungültigem Key muss abgelehnt werden.');
}
