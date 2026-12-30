<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Exception;

use InvalidArgumentException;

/** Zeile hat keinen freigegebenen Schreib-Writer (BPM-RIGHT-CHANGE). */
final class RightChangeNotSupportedException extends InvalidArgumentException {
}
