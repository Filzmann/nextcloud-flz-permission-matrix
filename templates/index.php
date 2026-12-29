<?php
$hasMatrixAccess = (bool)($_['hasMatrixAccess'] ?? false);
script('flz_permission_matrix', 'shared/app-shell');
script('flz_permission_matrix', 'shared/components');
script('flz_permission_matrix', 'shared/api-client');
script('flz_permission_matrix', 'modules/api');
script('flz_permission_matrix', 'shared/overlay');
script('flz_permission_matrix', 'admin-access');
if ($hasMatrixAccess) {
    script('flz_permission_matrix', 'shared/ui');
    script('flz_permission_matrix', 'shared/tabs');
    script('flz_permission_matrix', 'modules/render');
    script('flz_permission_matrix', 'main');
}
if ($_['can_manage'] ?? false) {
    script('flz_permission_matrix', 'admin');
    script('flz_permission_matrix', 'manage-overlay');
}
style('flz_permission_matrix', 'style');
?>

<div id="permission-matrix-app" class="flz-app-shell" data-can-scan="<?php p($_['can_scan'] ? '1' : '0'); ?>" data-can-manage="<?php p($_['can_manage'] ? '1' : '0'); ?>" data-can-approve="<?php p($_['can_approve'] ? '1' : '0'); ?>">
<?php require __DIR__ . '/partials/frontend/header.php'; ?>
    <?php if ($hasMatrixAccess): ?>
<?php require __DIR__ . '/partials/frontend/tabs.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-overview.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-setup.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-matrix.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-apps.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-groups.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-diffs.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-snapshots.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-changes.php'; ?>
<?php require __DIR__ . '/partials/frontend/view-settings.php'; ?>
    <?php endif; ?>

<?php require __DIR__ . '/partials/frontend/manage-overlay.php'; ?>
<?php require __DIR__ . '/partials/frontend/admin-access-overlay.php'; ?>
</div>
