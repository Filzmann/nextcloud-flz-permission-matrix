<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Controller;

use OCA\FlzPermissionMatrix\AppInfo\Application;
use OCA\FlzPermissionMatrix\Service\AccessService;
use OCA\FlzPermissionMatrix\Service\AuditLogService;
use OCA\FlzPermissionMatrix\Service\BrGroupConfigService;
use OCA\FlzPermissionMatrix\Service\ConfigService;
use OCA\FlzPermissionMatrix\Service\DpoSetupService;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

class PageController extends Controller {
    public function __construct(
        IRequest $request,
        private AccessService $access,
        private AuditLogService $auditLog,
        private TemporaryAdminAccessManager $temporaryAdminAccess,
        private ConfigService $config,
        private ?BrGroupConfigService $brGroups = null,
        private ?DpoSetupService $dpoSetup = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        $hasMatrixAccess = $this->access->canViewCurrentUser();
        $canManageAdminAccess = $this->temporaryAdminAccess->canManageGrants();
        $dpActive = false;
        try {
            $caps = \OCP\Server::get('\\OC\\CapabilitiesManager')->getCapabilities();
            $dp = $caps['flz_data_protection'] ?? null;
            $dpActive = is_array($dp) && ($dp['available'] ?? false) === true && ($dp['dpo_configured'] ?? false) === true;
        } catch (\Throwable $e) {
            $dpActive = false;
        }
        $showMissingAdminGrant = $dpActive && $this->temporaryAdminAccess->currentAdminNeedsGrant();
        if (!$hasMatrixAccess && !$canManageAdminAccess && !$showMissingAdminGrant) {
            $this->auditLog->record('page.index.denied');
            $response = new TemplateResponse(Application::APP_ID, 'denied');
            $response->setStatus(Http::STATUS_FORBIDDEN);

            return $response;
        }

        $canManage = $hasMatrixAccess && $this->access->canManageCurrentUser();

        $this->auditLog->record($hasMatrixAccess ? 'page.index' : 'page.index.admin_access');

        return new TemplateResponse(Application::APP_ID, 'index', [
            'can_scan' => $hasMatrixAccess && $this->access->canScanCurrentUser(),
            'can_manage' => $canManage,
            'can_approve' => $hasMatrixAccess && $this->access->canApproveCurrentUser(),
            'config' => $canManage ? $this->config->toArray() : [],
            'hasMatrixAccess' => $hasMatrixAccess,
            'canManageAdminAccess' => $canManageAdminAccess,
            'showMissingAdminGrant' => $showMissingAdminGrant,
            'showAdminAccessLink' => $canManageAdminAccess && $showMissingAdminGrant,
            'br_setup' => $canManage ? $this->brGroups?->state() : null,
            'dpo_setup' => $canManage ? $this->dpoSetup?->state() : null,
        ]);
    }
}
