<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

/**
 * A decrypted value, with the kind it was read as.
 */
class ValueDecryptionResult
{
    public function __construct(
        public readonly string $kind,
        public readonly mixed $value,
    ) {}
}
