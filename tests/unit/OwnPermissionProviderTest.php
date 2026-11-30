<?php

declare(strict_types=1);

use OCA\FlzPermissionMatrix\Adapter\PermissionMatrixAccessAdapter;
use OCA\FlzPermissionMatrix\Permission\OwnPermissionProvider;
use OCA\FlzPermissionMatrix\Service\BrMembershipService;
use OCA\FlzPermissionMatrix\Service\InventoryService;

class OwnProviderInventory extends InventoryService
{
    public function __construct(private bool $enabled = true)
    {
    }

    public function isAppEnabled(string $appId): bool
    {
        return $this->enabled && $appId === 'flz_permission_matrix';
    }

    public function groups(): array
    {
        return ['BR-Synthetic', 'Datenschutzbeauftragte', 'unrelated'];
    }
}

class OwnProviderBrMembership extends BrMembershipService
{
    public function __construct(private ?string $groupId = 'BR-Synthetic')
    {
    }

    public function memberGroupId(): ?string
    {
        return $this->groupId;
    }
}

$adapter = new PermissionMatrixAccessAdapter(new OwnProviderInventory(), new OwnProviderBrMembership());
$provider = new OwnPermissionProvider($adapter);
$result = $provider->collect();
assertSameValue('flz_permission_matrix', $provider->descriptor()->appId(), 'The public provider must describe this app.');
assertSameValue(true, $result->complete(), 'The existing adapter has complete coverage for all native groups.');
assertSameValue(6, count($result->rules()), 'All six existing app permissions must be publicly available.');

foreach ($adapter->collect()->rows() as $index => $row)
{
    $rule = $result->rules()[$index];
    $native = $row->accessRules()[0]->toArray();
    assertSameValue($native['permission'], $rule->permission(), 'Provider permission IDs must derive from the existing adapter.');
    assertSameValue($native['condition'], $rule->condition()->toArray(), 'All group and actor conditions must survive the public projection.');
    assertSameValue($native['source'], $rule->source(), 'The public projection must retain its real authority.');
}

$rules = [];
foreach ($result->rules() as $rule)
{
    $rules[$rule->permission()] = $rule;
}
assertSameValue(
    ['operator' => 'group', 'group_id' => 'Datenschutzbeauftragte'],
    $rules['matrix.temporary-admin-access.manage']->condition()->toArray(),
    'Native admin status or an app-admin grant must never grant management of those grants.',
);
$manage = $rules['matrix.config.manage']->condition()->toArray();
assertSameValue(
    [
        'operator' => 'all',
        'children' => [
            ['operator' => 'nextcloud-admin'],
            ['operator' => 'app-admin-grant'],
        ],
    ],
    $manage['children'][0],
    'Administrative access must require both native admin status and the active app-local grant.',
);
assertSameValue(false, str_contains(json_encode($manage, JSON_THROW_ON_ERROR), 'BR-Synthetic'), 'BR identity must never grant configuration rights.');

$missing = new OwnPermissionProvider(new PermissionMatrixAccessAdapter(new OwnProviderInventory(), new OwnProviderBrMembership(null)));
assertSameValue(false, $missing->collect()->complete(), 'Missing organization identity must remain visibly partial.');
assertSameValue(true, $missing->collect()->warnings() !== [], 'Missing identity must retain the adapter warning.');
assertSameValue(false, str_contains(json_encode(array_map(static fn($rule) => $rule->condition()->toArray(), $missing->collect()->rules()), JSON_THROW_ON_ERROR), 'BR-Synthetic'), 'Missing identity must grant no BR-derived permission.');

echo 'Own permission provider tests passed' . PHP_EOL;
