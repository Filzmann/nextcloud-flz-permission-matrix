<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Controller;

use InvalidArgumentException;
use OCA\FlzPermissionMatrix\AppInfo\AppId;
use OCA\FlzPermissionMatrix\Service\AdminWriteService;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessController as SharedTemporaryAdminAccessController;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Dünner DI-Adapter: Die eigentliche Vollzugriffs-API liegt im Kategorie-A-Bundle
 * (ADR 0004); diese Klasse reicht nur die appId durch, damit die Routen unchanged
 * bleiben. Das explizite Opt-in der Domäne admin_grant (AdminWriteContract V1)
 * bleibt app-lokal vor die Bundle-API geschaltet.
 */
final class TemporaryAdminAccessController extends SharedTemporaryAdminAccessController
{
    /** @var IL10N|null lokales Exemplar; das Eltern-l10n ist private und hier nicht sichtbar. */
    private ?IL10N $l10n;

    public function __construct(
        IRequest $request,
        TemporaryAdminAccessManager $manager,
        LoggerInterface $logger,
        ?IL10N $l10n = null,
        private ?AdminWriteService $adminWrite = null,
    ) {
        parent::__construct(AppId::VALUE, $request, $manager, $logger, $l10n);
        $this->l10n = $l10n;
    }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    public function activate(string $targetUid, int $durationMinutes): JSONResponse
    {
        try {
            $this->adminWrite?->assertOptIn('admin_grant', $this->request->getParams()['opt_in'] ?? null);
        } catch (InvalidArgumentException $error) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_BAD_REQUEST);
        }

        return parent::activate($targetUid, $durationMinutes);
    }

    #[NoAdminRequired]
    public function revoke(string $targetUid): JSONResponse
    {
        try {
            $this->adminWrite?->assertOptIn('admin_grant', $this->request->getParams()['opt_in'] ?? null);
        } catch (InvalidArgumentException $error) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_BAD_REQUEST);
        }

        return parent::revoke($targetUid);
    }
}
