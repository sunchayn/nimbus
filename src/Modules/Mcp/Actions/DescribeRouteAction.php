<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\Actions;

use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationGlobalHeaders;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\RouteDescriptionResult;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Mcp\Services\ApplicationScope;

/** @final */
class DescribeRouteAction
{
    public function __construct(
        private readonly ExtractRoutesByApplicationAction $extractRoutesByApplicationAction,
        private readonly ApplicationScope $applicationScope,
    ) {}

    /**
     * @throws McpToolException
     */
    public function execute(string $route, ?string $application = null): RouteDescriptionResult
    {
        $routesByApplication = $this->extractRoutesByApplicationAction->execute(application: $application);

        $applicationRoute = $routesByApplication->findRouteOrFail($route);

        $generatedHeaders = $this->applicationScope->run(
            application: $applicationRoute->application,
            callback: fn (ActiveApplicationResolver $resolver): array => ApplicationGlobalHeaders::fromResolver($resolver)->generated,
        );

        return new RouteDescriptionResult(
            applicationRoute: $applicationRoute,
            isMultiApplication: $routesByApplication->isMultiApplication,
            generatedHeaders: $generatedHeaders,
        );
    }
}
