<?php
script('flz_permission_matrix', 'shared/components');
script('flz_permission_matrix', 'shared/api-client');
script('flz_permission_matrix', 'modules/api');
script('flz_permission_matrix', 'admin');
style('flz_permission_matrix', 'style');
$config = $_['config'];
require __DIR__ . '/partials/frontend/settings-form.php';
require __DIR__ . '/partials/frontend/demo-panel.php';
