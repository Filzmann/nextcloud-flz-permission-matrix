<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use DomainException;
use OCA\FlzPermissionMatrix\Db\SnapshotMapper;
use OCA\FlzPermissionMatrix\Model\Snapshot;

class BaselineService {
    public function __construct(
        private ConfigService $config,
        private SnapshotMapper $snapshots
    ) {
    }

    public function currentBaselineId(): string {
        return $this->config->baselineSnapshot();
    }

    public function currentBaseline(): ?Snapshot {
        $baselineId = $this->currentBaselineId();
        if ($baselineId === '') {
            return null;
        }

        return $this->snapshots->find($baselineId);
    }

    public function setBaseline(string $snapshotId): Snapshot {
        $snapshot = $this->snapshots->find($snapshotId);
        if ($snapshot === null) {
            throw new DomainException('Snapshot nicht gefunden.');
        }

        $this->config->setBaselineSnapshot($snapshotId);

        return $snapshot;
    }

    /**
     * DP-10 Lifecycle (Entfernen): Entfernt die Vergleichs-Baseline.
     *
     * Idempotent: ist keine Baseline gesetzt, wird null geliefert und nichts geaendert.
     *
     * @return string|null die entfernte Baseline-Snapshot-ID oder null bei leerem Zustand
     */
    public function clearBaseline(): ?string {
        $previous = $this->currentBaselineId();
        if ($previous === '') {
            return null;
        }

        $this->config->setBaselineSnapshot('');

        return $previous;
    }
}
