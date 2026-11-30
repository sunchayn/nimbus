<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\Actions;

use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationRoute;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\RouteListResult;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Routes\DataTransferObjects\ExtractedRoute;

/** @final */
class ListRoutesAction
{
    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 200;

    public function __construct(private readonly ExtractRoutesByApplicationAction $extractRoutesByApplicationAction) {}

    /**
     * @throws McpToolException
     */
    public function execute(
        ?string $search = null,
        ?string $method = null,
        ?string $prefix = null,
        int $limit = self::DEFAULT_LIMIT,
        ?string $application = null,
    ): RouteListResult {
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $routesByApplication = $this->extractRoutesByApplicationAction->execute(application: $application);

        $matchingRoutes = $routesByApplication
            ->perMethod()
            ->filter(fn (ApplicationRoute $applicationRoute): bool => $this->matches(
                route: $applicationRoute->route,
                search: $search,
                method: $method,
                prefix: $prefix,
            ))
            ->values();

        return new RouteListResult(
            applicationRoutes: $matchingRoutes->take($limit)->values()->all(),
            total: $matchingRoutes->count(),
            truncated: $matchingRoutes->count() > $limit,
            isMultiApplication: $routesByApplication->isMultiApplication,
        );
    }

    private function matches(
        ExtractedRoute $route,
        ?string $search,
        ?string $method,
        ?string $prefix,
    ): bool {
        if ($method !== null && strcasecmp($method, $route->method()) !== 0) {
            return false;
        }

        if ($prefix !== null && ! str_starts_with(trim($route->uri->value, '/'), trim($prefix, '/'))) {
            return false;
        }

        if ($search === null || $search === '') {
            return true;
        }

        $keywords = implode(' ', $route->keywords);

        return str_contains(strtolower("{$route->id()} {$keywords}"), strtolower($search));
    }
}
