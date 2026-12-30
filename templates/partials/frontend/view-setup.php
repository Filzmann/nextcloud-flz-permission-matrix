    <?php if ($_['can_manage']): ?>
    <section id="pm-view-setup" class="pm-view <?= $initialTab === 'setup' ? 'active' : '' ?>" role="tabpanel" aria-labelledby="pm-tab-setup" <?= $initialTab === 'setup' ? '' : 'hidden' ?>>
        <div id="pm-setup"></div>
        <div id="pm-dpo-setup"></div>
    </section>
    <?php endif; ?>
