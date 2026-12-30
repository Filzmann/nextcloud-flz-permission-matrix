<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

use OCP\IL10N;
use OCP\IUser;

/** Nur kontobezogene Sichtbarkeit, ohne das Laden einzelner Fachdaten. */
final class SuiteViewProvider
{
    public function __construct(
        private AccessService $access,
        private IL10N $l10n,
    )
    {
    }

    /** @return array{visible:bool,sections:list<array{label:string,controls:list<string>}>,complete:bool} */
    public function view(IUser $target, bool $includeControls): array
    {
        $uid = $target->getUID();
        $sections = [];
        $visible = $this->access->canViewUserId($uid);
        if ($visible && $includeControls)
        {
            $manage = $this->access->canManageUserId($uid);
            $actions = [];
            if ($this->access->canScanUserId($uid))
            {
                $actions[] = $this->l10n->t('Scan');
            }
            if ($manage)
            {
                $actions[] = $this->l10n->t('Baseline');
                $actions[] = $this->l10n->t('Baseline entfernen');
                $actions[] = $this->l10n->t('Verwaltung');
            }
            $sections[] = [
                'label' => $this->l10n->t('Übersicht'),
                'controls' => array_merge($actions, ['JSON', 'CSV', 'Markdown', 'HTML']),
            ];
            $labels = [
                $this->l10n->t('Matrix'),
                $this->l10n->t('Apps'),
                $this->l10n->t('Gruppen'),
                $this->l10n->t('Abweichungen'),
                $this->l10n->t('Snapshots'),
            ];
            if ($manage)
            {
                $labels[] = $this->l10n->t('Erststart');
                $labels[] = $this->l10n->t('Einstellungen');
            }
            foreach ($labels as $label)
            {
                $sections[] = ['label' => $label, 'controls' => []];
            }
        }

        return [
            'visible' => $visible,
            'sections' => $sections,
            'complete' => !$visible || !$includeControls,
        ];
    }
}
