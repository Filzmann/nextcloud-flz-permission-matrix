<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Db;

use DateTimeImmutable;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Dokumentierte Rechteänderungen (BPM-RIGHT-CHANGE): Revisionssicherer Verlauf
 * für die BR-Prüfung im Überprüfungszeitraum. App-eigene Tabelle, keine
 * Fremdtabelle.
 */
class RightChangeMapper {
    public const TABLE = 'flz_pm_right_changes';

    public function __construct(
        private IDBConnection $db,
    ) {
    }

    /**
     * @return array{row_key:string,app_id:string,object_type:string,object:string,group_key:string,action:string,before_value:string,after_value:string,actor:string,created_at:string}
     */
    public function insert(array $change): void {
        $qb = $this->db->getQueryBuilder();
        $qb->insert(self::TABLE)
            ->values([
                'row_key' => $qb->createNamedParameter($change['row_key']),
                'app_id' => $qb->createNamedParameter($change['app_id']),
                'object_type' => $qb->createNamedParameter($change['object_type']),
                'object' => $qb->createNamedParameter($change['object']),
                'group_key' => $qb->createNamedParameter($change['group_key']),
                'action' => $qb->createNamedParameter($change['action']),
                'before_value' => $qb->createNamedParameter($change['before_value']),
                'after_value' => $qb->createNamedParameter($change['after_value']),
                'actor' => $qb->createNamedParameter($change['actor']),
                'created_at' => $qb->createNamedParameter(new DateTimeImmutable(), IQueryBuilder::PARAM_DATE),
            ]);
        $qb->executeStatement();
    }

    /**
     * @return list<array{row_key:string,app_id:string,object_type:string,object:string,group_key:string,action:string,before_value:string,after_value:string,actor:string,created_at:string}>
     */
    public function listBetween(?string $from, ?string $to): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('row_key', 'app_id', 'object_type', 'object', 'group_key', 'action', 'before_value', 'after_value', 'actor', 'created_at')
            ->from(self::TABLE)
            ->orderBy('created_at', 'ASC')
            ->addOrderBy('id', 'ASC');
        if ($from !== null && $from !== '') {
            $qb->andWhere($qb->expr()->gte('created_at', $qb->createNamedParameter(new DateTimeImmutable($from), IQueryBuilder::PARAM_DATE)));
        }
        if ($to !== null && $to !== '') {
            $qb->andWhere($qb->expr()->lte('created_at', $qb->createNamedParameter(new DateTimeImmutable($to . ' 23:59:59'), IQueryBuilder::PARAM_DATE)));
        }
        $result = $qb->executeQuery();
        $rows = [];
        while ($row = $result->fetch()) {
            $rows[] = [
                'row_key' => (string)$row['row_key'],
                'app_id' => (string)$row['app_id'],
                'object_type' => (string)$row['object_type'],
                'object' => (string)$row['object'],
                'group_key' => (string)$row['group_key'],
                'action' => (string)$row['action'],
                'before_value' => (string)$row['before_value'],
                'after_value' => (string)$row['after_value'],
                'actor' => (string)$row['actor'],
                'created_at' => (string)$row['created_at'],
            ];
        }
        $result->closeCursor();

        return $rows;
    }
}
