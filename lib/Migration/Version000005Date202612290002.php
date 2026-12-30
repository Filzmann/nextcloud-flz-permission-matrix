<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Migration;

use Closure;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Widening von before_value/after_value in flz_pm_right_changes auf TEXT.
 *
 * Grund: Steht eine App (z. B. activity) nicht auf "für alle Gruppen", sondern auf
 * einer expliziten Gruppenliste, ist der JSON-Vorher/Nachher-Wert der Audit-Zeile
 * deutlich länger als 255 Zeichen — der Insert schlug mit "Data too long" fehl und
 * die Rechteänderung wurde ohne revisionssicheren Nachweis ausgeführt.
 *
 * Hinweis zum Schema-Diff: MySQL/MariaDB liest TINYTEXT als TextType mit length=255
 * zurück, und der DBAL-Comparator vergleicht length bei TextType nicht — changeColumn
 * allein erzeugt dort kein ALTER. Deshalb zusätzlich postSchemaChange mit idempotentem
 * MODIFY auf TEXT. Auf anderen Plattformen (z. B. Postgres) greift der Type-Wechsel
 * varchar -> text regulär im Schema-Diff.
 */
final class Version000005Date202612290002 extends SimpleMigrationStep {
    public function __construct(
        private IDBConnection $db,
    ) {
    }

    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if (!$schema->hasTable('flz_pm_right_changes')) {
            // Frische Installation: die Tabelle wird von Version000004 angelegt.
            return $schema;
        }
        $table = $schema->getTable('flz_pm_right_changes');
        $textType = \Doctrine\DBAL\Types\Type::getType(Types::TEXT);
        foreach (['before_value', 'after_value'] as $column) {
            if ($table->hasColumn($column)) {
                $table->changeColumn($column, ['type' => $textType, 'notnull' => true, 'length' => 65535]);
            }
        }
        return $schema;
    }

    public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
        $platform = $this->db->getDatabasePlatform();
        if (!$platform instanceof MySQLPlatform && !$platform instanceof MariaDBPlatform) {
            return;
        }
        // information_schema per Raw-SQL: Der QueryBuilder würde den Tabellennamen
        // mit dem oc_-Präfix versehen (oc_information_schema.columns).
        $tableName = ($options['tablePrefix'] ?? 'oc_') . 'flz_pm_right_changes';
        $result = $this->db->executeQuery(
            'SELECT column_name, data_type FROM information_schema.columns'
            . ' WHERE table_schema = DATABASE() AND table_name = ? AND column_name IN (?, ?)',
            [$tableName, 'before_value', 'after_value']
        );
        $tiny = [];
        while ($row = $result->fetch()) {
            if (strtolower((string)$row['data_type']) === 'tinytext') {
                $tiny[] = (string)$row['column_name'];
            }
        }
        $result->closeCursor();
        if ($tiny === []) {
            return;
        }
        $modifies = implode(', ', array_map(
            static fn(string $column): string => 'MODIFY `' . $column . '` TEXT NOT NULL',
            $tiny
        ));
        $this->db->executeStatement('ALTER TABLE `*PREFIX*flz_pm_right_changes` ' . $modifies);
    }
}
