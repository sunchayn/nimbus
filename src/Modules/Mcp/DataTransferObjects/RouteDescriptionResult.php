<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

/**
 * A route to describe, with the generated headers of its application.
 */
class RouteDescriptionResult
{
    /**
     * @param  bool  $isMultiApplication  Indicates if more than one application is configured.
     * @param  array<string, string>  $generatedHeaders  The header names with their generator alias.
     */
    public function __construct(
        public readonly ApplicationRoute $applicationRoute,
        public readonly bool $isMultiApplication,
        public readonly array $generatedHeaders,
    ) {}
}
