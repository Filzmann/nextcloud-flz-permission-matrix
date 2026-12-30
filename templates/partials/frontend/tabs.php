    <div id="pm-notice" class="pm-notice" role="status" aria-live="polite" aria-atomic="true" hidden></div>

    <?php $initialTab = ($_['can_manage'] && !(($_['br_setup']['app_configured'] ?? false))) ? 'setup' : 'overview'; ?>
    <nav class="pm-tabs flz-tabs" role="tablist" aria-label="Ansichten der Berechtigungsmatrix">
        <button type="button" id="pm-tab-overview" data-tab="overview" role="tab" aria-selected="<?= $initialTab === 'overview' ? 'true' : 'false' ?>" tabindex="<?= $initialTab === 'overview' ? '0' : '-1' ?>" aria-controls="pm-view-overview" class="<?= $initialTab === 'overview' ? 'active' : '' ?>">Übersicht</button>
        <button type="button" id="pm-tab-matrix" data-tab="matrix" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-matrix">Matrix</button>
        <button type="button" id="pm-tab-apps" data-tab="apps" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-apps">Apps</button>
        <button type="button" id="pm-tab-groups" data-tab="groups" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-groups">Gruppen</button>
        <button type="button" id="pm-tab-diffs" data-tab="diffs" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-diffs">Abweichungen</button>
        <button type="button" id="pm-tab-snapshots" data-tab="snapshots" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-snapshots">Snapshots</button>
        <button type="button" id="pm-tab-changes" data-tab="changes" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-changes">Änderungen</button>
        <?php if ($_['can_manage']): ?><button type="button" id="pm-tab-setup" data-tab="setup" role="tab" aria-selected="<?= $initialTab === 'setup' ? 'true' : 'false' ?>" tabindex="<?= $initialTab === 'setup' ? '0' : '-1' ?>" aria-controls="pm-view-setup" class="<?= $initialTab === 'setup' ? 'active' : '' ?>">Erststart</button><?php endif; ?>
        <?php if ($_['can_manage']): ?><button type="button" id="pm-tab-settings" data-tab="settings" role="tab" aria-selected="false" tabindex="-1" aria-controls="pm-view-settings">Einstellungen</button><?php endif; ?>
    </nav>

