    <div id="pm-notice" class="pm-notice" role="status" aria-live="polite" aria-atomic="true" hidden></div>

    <?php // Erststart und Einstellungen sind zusammengelegt: bei offenem Erststart ist der
          // Einstellungen-Tab initial aktiv und alle uebrigen Tabs sind deaktiviert. ?>
    <?php $setupOpen = ($_['can_manage'] && !(($_['br_setup']['app_configured'] ?? false))); $initialTab = $setupOpen ? 'settings' : 'overview'; ?>
    <nav class="pm-tabs flz-tabs" role="tablist" aria-label="Ansichten der Berechtigungsmatrix">
        <button type="button" id="pm-tab-overview" data-tab="overview" role="tab" aria-selected="<?= $initialTab === 'overview' ? 'true' : 'false' ?>" tabindex="<?= $initialTab === 'overview' ? '0' : '-1' ?>" aria-controls="pm-view-overview" class="<?= $initialTab === 'overview' ? 'active' : '' ?>" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Übersicht</button>
        <button type="button" id="pm-tab-matrix" data-tab="matrix" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-matrix" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Matrix</button>
        <button type="button" id="pm-tab-apps" data-tab="apps" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-apps" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Apps</button>
        <button type="button" id="pm-tab-groups" data-tab="groups" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-groups" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Gruppen</button>
        <button type="button" id="pm-tab-diffs" data-tab="diffs" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-diffs" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Abweichungen</button>
        <button type="button" id="pm-tab-snapshots" data-tab="snapshots" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-snapshots" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Snapshots</button>
        <button type="button" id="pm-tab-changes" data-tab="changes" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-changes" <?= $setupOpen ? 'disabled aria-disabled="true"' : '' ?>>Änderungen</button>
        <?php if ($_['can_manage']): ?><button type="button" id="pm-tab-settings" data-tab="settings" role="tab" aria-selected="<?= $initialTab === 'settings' ? 'true' : 'false' ?>" tabindex="<?= $initialTab === 'settings' ? '0' : '-1' ?>" aria-controls="pm-view-settings" class="<?= $initialTab === 'settings' ? 'active' : '' ?>">Einstellungen</button><?php endif; ?>
    </nav>

