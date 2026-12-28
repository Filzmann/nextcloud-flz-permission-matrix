<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Additive, idempotente Tabelle für dokumentierte Rechteänderungen (BPM-RIGHT-CHANGE):
 * Jede von der DPO gewährte/entfernte Berechtigung wird mit Vorher/Nachher, Actor
 * und Zeitstempel festgehalten, damit der BR sie im Überprüfungszeitraum prüfen kann.
 */
final class Version000004Date202612290001 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if (!$schema->hasTable('flz_pm_right_changes')) {
            $table = $schema->createTable('flz_pm_right_changes');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('row_key', Types::STRING, ['length' => 40, 'notnull' => true]);
            $table->addColumn('app_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('object_type', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('object', Types::STRING, ['length' => 255, 'notnull' => true]);
            $table->addColumn('group_key', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('action', Types::STRING, ['length' => 16, 'notnull' => true]);
            $table->addColumn('before_value', Types::STRING, ['length' => 255, 'notnull' => true]);
            $table->addColumn('after_value', Types::STRING, ['length' => 255, 'notnull' => true]);
            $table->addColumn('actor', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
            $table->setPrimaryKey(['id'], 'flz_pm_right_changes_pk');
            $table->addIndex(['row_key', 'group_key'], 'flz_pm_rc_row_group');
            $table->addIndex(['created_at'], 'flz_pm_rc_created');
        }
        return $schema;
    }
}
