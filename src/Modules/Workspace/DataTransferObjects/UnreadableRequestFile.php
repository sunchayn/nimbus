<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects;

/**
 * A request file that the scan skipped, with the reason.
 */
class UnreadableRequestFile
{
    public function __construct(
        public readonly string $relativeFilepath,
        public readonly string $message,
    ) {}
}
