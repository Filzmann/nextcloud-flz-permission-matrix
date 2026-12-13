<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\ProductFamily;

/**
 * App-lokale Deklaration der Produktfamilie (ProductFamily-V1-Vertrag, siehe
 * Parent docs/architecture.md). Einzige Quelle in dieser App für Familie,
 * Menü-Label, Reihenfolge innerhalb der Familie, Route und Menü-Flag; OrgSuite
 * liest sie über die ProductFamilyCapability aus und pflegt keine eigene Liste.
 */
final class ProductFamily {
    public const FAMILY = 'ds';
    public const NAVIGATION_LABEL = 'Berechtigungen';
    public const ORDER = 91;
    public const ROUTE = 'flz_permission_matrix.page.index';
    public const MENU = true;
}
