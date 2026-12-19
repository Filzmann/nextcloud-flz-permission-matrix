<?php

return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'api#state', 'url' => '/api/state', 'verb' => 'GET'],
        ['name' => 'api#scan', 'url' => '/api/scan', 'verb' => 'POST'],
        ['name' => 'api#snapshots', 'url' => '/api/snapshots', 'verb' => 'GET'],
        ['name' => 'api#setBaseline', 'url' => '/api/baseline/{snapshotId}', 'verb' => 'POST'],
        ['name' => 'api#clearBaseline', 'url' => '/api/baseline', 'verb' => 'DELETE'],
        ['name' => 'api#diff', 'url' => '/api/diff/{snapshotA}/{snapshotB}', 'verb' => 'GET'],
        ['name' => 'api#exportLatest', 'url' => '/api/export/{format}', 'verb' => 'GET'],
        ['name' => 'api#exportSnapshot', 'url' => '/api/export/{format}/{snapshotId}', 'verb' => 'GET'],
        ['name' => 'config#get', 'url' => '/api/config', 'verb' => 'GET'],
        ['name' => 'config#save', 'url' => '/api/config', 'verb' => 'POST'],
        ['name' => 'br_setup#get', 'url' => '/api/br-setup', 'verb' => 'GET'],
        ['name' => 'br_setup#save', 'url' => '/api/br-setup', 'verb' => 'POST'],
        ['name' => 'temporary_admin_access#status', 'url' => '/api/admin/full-access', 'verb' => 'GET'],
        ['name' => 'temporary_admin_access#activate', 'url' => '/api/admin/full-access', 'verb' => 'POST'],
        ['name' => 'temporary_admin_access#revoke', 'url' => '/api/admin/full-access/{targetUid}', 'verb' => 'DELETE'],
        ['name' => 'demo_admin#install', 'url' => '/api/admin/demo-pack/install', 'verb' => 'POST'],
        ['name' => 'demo_admin#cleanup', 'url' => '/api/admin/demo-pack/cleanup', 'verb' => 'POST'],
    ],
];
