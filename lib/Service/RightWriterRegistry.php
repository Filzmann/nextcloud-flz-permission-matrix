<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Service;

/** @internal */
final class RightWriterRegistry {
    /** @param list<RightWriterInterface> $writers */
    public function __construct(
        private array $writers = [],
    ) {
    }

    public function writerFor(string $objectType, string $object, string $appId): ?RightWriterInterface {
        foreach ($this->writers as $writer) {
            if ($writer->supports($objectType, $object, $appId)) {
                return $writer;
            }
        }

        return null;
    }
}
