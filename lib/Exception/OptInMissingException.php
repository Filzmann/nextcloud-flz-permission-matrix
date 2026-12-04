<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Exception;

use InvalidArgumentException;

/** Wird geworfen, wenn eine schreibende Verwaltungsaktion ohne explizites Opt-in der Domäne aufgerufen wird. */
final class OptInMissingException extends InvalidArgumentException {
}
