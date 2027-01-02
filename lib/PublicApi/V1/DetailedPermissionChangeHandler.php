<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

/**
 * Additive Detail-Stufe des PermissionChangeHandler (V1, nur additive Erweiterung).
 *
 * Für Apps, deren Matrixzeilen sich ein Objekt-Label teilen (z. B. mehrere
 * Operationen auf demselben fachlichen Objekt), reichen objectType/object nicht
 * zur Identifikation; der Permission-Key (MatrixRow.permissionType, z. B. die
 * Capability-ID) unterscheidet die Zeilen eindeutig. Der ProviderDelegatingWriter
 * nutzt diese Methoden, sobald der Handler dieses Interface implementiert, und
 * fällt sonst auf die Basis-Methoden zurück.
 */
interface DetailedPermissionChangeHandler extends PermissionChangeHandler {
    public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool;

    /**
     * @return array{before:string,after:string}
     */
    public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;

    /**
     * @return array{before:string,after:string}
     */
    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
}
