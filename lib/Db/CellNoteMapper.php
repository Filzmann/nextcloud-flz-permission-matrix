<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Db;

use DateTimeImmutable;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * App-eigene Bewertungs-Notizen pro Matrixzeile (BPM-CELL-EDIT).
 * Ist-Rechte bleiben read-only Projektion; hier liegen ausschließlich
 * manuell gepflegte Bewertungen (Zeilenschlüssel = MatrixRow::key()).
 */
class CellNoteMapper {
    public const TABLE = 'flz_pm_cell_notes';

    public function __construct(
        private IDBConnection $db,
    ) {
    }

    /** @return array{note:string,updated_by:string,updated_at:string}|null */
    public function findByRowKey(string $rowKey): ?array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('note', 'updated_by', 'updated_at')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('row_key', $qb->createNamedParameter($rowKey)));
        $row = $qb->executeQuery()->fetch();
        $qb->executeQuery()->closeCursor();
        if (!is_array($row)) {
            return null;
        }

        return [
            'note' => (string)$row['note'],
            'updated_by' => (string)$row['updated_by'],
            'updated_at' => (string)$row['updated_at'],
        ];
    }

    public function upsert(string $rowKey, string $note, string $userId): void {
        $existing = $this->findByRowKey($rowKey);
        $qb = $this->db->getQueryBuilder();
        if ($existing === null) {
            $qb->insert(self::TABLE)
                ->values([
                    'row_key' => $qb->createNamedParameter($rowKey),
                    'note' => $qb->createNamedParameter($note),
                    'updated_by' => $qb->createNamedParameter($userId),
                    'updated_at' => $qb->createNamedParameter(new DateTimeImmutable(), IQueryBuilder::PARAM_DATE),
                ]);
        } else {
            $qb->update(self::TABLE)
                ->set('note', $qb->createNamedParameter($note))
                ->set('updated_by', $qb->createNamedParameter($userId))
                ->set('updated_at', $qb->createNamedParameter(new DateTimeImmutable(), IQueryBuilder::PARAM_DATE))
                ->where($qb->expr()->eq('row_key', $qb->createNamedParameter($rowKey)));
        }
        $qb->executeStatement();
    }

    public function deleteByRowKey(string $rowKey): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('row_key', $qb->createNamedParameter($rowKey)));

        return $qb->executeStatement() > 0;
    }

    /** @return array<string,array{note:string,updated_by:string,updated_at:string}> */
    public function all(): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('row_key', 'note', 'updated_by', 'updated_at')->from(self::TABLE);
        $result = $qb->executeQuery();
        $rows = [];
        while ($row = $result->fetch()) {
            $rows[(string)$row['row_key']] = [
                'note' => (string)$row['note'],
                'updated_by' => (string)$row['updated_by'],
                'updated_at' => (string)$row['updated_at'],
            ];
        }
        $result->closeCursor();

        return $rows;
    }
}
