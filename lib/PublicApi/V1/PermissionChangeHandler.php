<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

/**
 * Schreib-Gegenstück zum PermissionProvider (BPM-RIGHT-CHANGE-DURCHREICHUNG).
 *
 * Vertrag:
 * - Eine App registriert genau einen Handler über das
 *   RegisterPermissionChangeHandlersEvent; der Deskriptor muss dieselbe appId
 *   tragen wie die App und die Fähigkeit `right-change`deklarieren.
 * - supports() entscheidet pro Matrixzeile, ob die App das Recht nativ selbst
 *   verwaltet; nicht abgedeckte Zeilen bleiben in der Matrix read-only.
 * - grant()/revoke() ändern ausschließlich die native Rechtequelle der App über
 *   öffentliche Verträge und liefern Vorher/Nachher für die Revisionstabelle der
 *   Matrix; ein Fehler des Handlers darf keine Matrixdaten ändern.
 */
interface PermissionChangeHandler {
    public function descriptor(): PermissionChangeHandlerDescriptor;
    public function supports(string $objectType, string $object, string $appId): bool;

    /**
     * @return array{before:string,after:string}
     */
    public function grant(string $object, string $appId, string $group): array;

    /**
     * @return array{before:string,after:string}
     */
    public function revoke(string $object, string $appId, string $group): array;
}
