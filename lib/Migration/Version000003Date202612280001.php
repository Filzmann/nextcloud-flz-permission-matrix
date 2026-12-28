<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Additive, idempotente Tabelle für Bewertungs-Notizen pro Matrixzeile (BPM-CELL-EDIT). */
final class Version000003Date202612280001 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if (!$schema->hasTable('flz_pm_cell_notes')) {
            $table = $schema->createTable('flz_pm_cell_notes');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('row_key', Types::STRING, ['length' => 40, 'notnull' => true]);
            $table->addColumn('note', Types::TEXT, ['notnull' => false, 'default' => '']);
            $table->addColumn('updated_by', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
            $table->setPrimaryKey(['id'], 'flz_pm_cell_notes_pk');
            $table->addUniqueIndex(['row_key'], 'flz_pm_cell_notes_rowkey');
        }
        return $schema;
    }
}
