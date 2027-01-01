    <?php if ($_['can_manage']): ?>
    <section id="pm-view-settings" class="pm-view <?= $initialTab === 'settings' ? 'active' : '' ?>" role="tabpanel" aria-labelledby="pm-tab-settings" <?= $initialTab === 'settings' ? '' : 'hidden' ?>>
        <div id="pm-setup"></div>
        <div id="pm-dpo-setup"></div>
        <?php $config = $_['config']; require __DIR__ . '/settings-form.php'; ?>
    </section>
    <?php endif; ?>
