<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

/**
 * Schreib-Writer je Rechtequelle (BPM-RIGHT-CHANGE).
 *
 * Vertrag:
 * - Ein Writer ist nur für die Zeilen zuständig, für die supports() true
 *   liefert; alle anderen Zeilen bleiben read-only und werden strukturiert
 *   abgelehnt (kein stillschweigender No-Op).
 * - grant()/revoke() ändern ausschließlich die native Rechtequelle über
 *   öffentliche Verträge und liefern Vorher/Nachher für die RevisionsTabelle.
 */
interface RightWriterInterface {
    public function supports(string $objectType, string $object, string $appId): bool;

    /**
     * @return array{before:string,after:string}
     */
    public function grant(string $object, string $appId, string $group, string $objectType = '', string $permissionType = ''): array;

    /**
     * @return array{before:string,after:string}
     */
    public function revoke(string $object, string $appId, string $group, string $objectType = '', string $permissionType = ''): array;
}
