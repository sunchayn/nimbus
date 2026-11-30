<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

/**
 * A sample payload built for a route, with the notes about how it was built.
 */
class PayloadBuildResult
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $notes
     */
    public function __construct(
        public readonly string $route,
        public readonly string $mode,
        public readonly array $payload,
        public readonly array $notes,
    ) {}
}
