<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Permission;

use OCA\FlzPermissionMatrix\Adapter\PermissionMatrixAccessAdapter;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionCondition;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProvider;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderDescriptor;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderResult;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionRule;

/** Exposes the existing app-owned access inventory without a second rights source. */
final class OwnPermissionProvider implements PermissionProvider
{
    public function __construct(private PermissionMatrixAccessAdapter $adapter)
    {
    }

    public function descriptor(): PermissionProviderDescriptor
    {
        return new PermissionProviderDescriptor('flz_permission_matrix', 'Berechtigungsmatrix', '1.0', ['permissions']);
    }

    public function collect(): PermissionProviderResult
    {
        $projection = $this->adapter->collect();
        $rules = [];
        foreach ($projection->rows() as $row)
        {
            foreach ($row->accessRules() as $accessRule)
            {
                $native = $accessRule->toArray();
                $rules[] = new PermissionRule(
                    $row->objectType(),
                    $row->objectName(),
                    $row->detail(),
                    $native['permission'],
                    $row->permissionType(),
                    $native['effect'],
                    $native['scope'],
                    $this->condition($native['condition']),
                    $native['source'],
                    $native['confidence'],
                );
            }
        }

        return new PermissionProviderResult($rules, $projection->warnings() === [], $projection->warnings());
    }

    private function condition(array $condition): PermissionCondition
    {
        return match ($condition['operator'])
        {
            'group' => PermissionCondition::group($condition['group_id']),
            'all' => PermissionCondition::all(array_map($this->condition(...), $condition['children'])),
            'any' => PermissionCondition::any(array_map($this->condition(...), $condition['children'])),
            'self' => PermissionCondition::self(),
            'authenticated' => PermissionCondition::authenticated(),
            'nextcloud-admin' => PermissionCondition::nextcloudAdmin(),
            'app-admin-grant' => PermissionCondition::temporaryAppAdminGrant(),
        };
    }
}
