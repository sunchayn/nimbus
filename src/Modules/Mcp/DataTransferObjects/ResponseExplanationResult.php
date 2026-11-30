<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

/**
 * The explanation of a request sent earlier, with the route and the status it answered with.
 */
class ResponseExplanationResult
{
    public function __construct(
        public readonly string $sentRequestId,
        public readonly ?string $route,
        public readonly int $status,
        public readonly ResponseExplanation $explanation,
    ) {}
}
