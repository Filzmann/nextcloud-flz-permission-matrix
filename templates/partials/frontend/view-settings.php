    <?php if ($_['can_manage']): ?>
    <section id="pm-view-settings" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-settings" hidden>
        <?php $config = $_['config']; require __DIR__ . '/settings-form.php'; ?>
    </section>
    <?php endif; ?>
