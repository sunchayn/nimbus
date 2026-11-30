<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

/**
 * The routes that match a listing, up to its limit, with the number of all matches.
 */
class RouteListResult
{
    /**
     * @param  array<int, ApplicationRoute>  $applicationRoutes  One entry per route and method.
     * @param  bool  $isMultiApplication  Indicates if more than one application is configured.
     */
    public function __construct(
        public readonly array $applicationRoutes,
        public readonly int $total,
        public readonly bool $truncated,
        public readonly bool $isMultiApplication,
    ) {}
}
