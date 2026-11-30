<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Mcp\Routes\Tools;

use Mcp\Schema\Tool;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ListRoutesAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationRoute;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;

class ListRoutesTool extends NimbusTool
{
    public function __construct(
        private readonly ListRoutesAction $listRoutesAction,
    ) {}

    public function definition(): Tool
    {
        return self::defineTool(
            name: 'nimbus_list_routes',
            description: 'Lists the routes Nimbus extracted from the application. Each route has an id such as `POST api/users` to use in the other tools.',
            properties: [
                'search' => self::stringProperty('Text to look for in the route id, URI, or name.'),
                'method' => self::stringProperty('Only routes using this HTTP method.'),
                'prefix' => self::stringProperty('Only routes whose URI starts with this path.'),
                'limit' => self::integerProperty('Most routes to return. The default is 50 and the maximum is 200.'),
                'application' => self::applicationProperty(),
            ],
            annotations: self::readOnly(),
        );
    }

    protected function handle(array $arguments): array
    {
        $routeListResult = $this->listRoutesAction->execute(
            search: $arguments['search'] ?? null,
            method: $arguments['method'] ?? null,
            prefix: $arguments['prefix'] ?? null,
            limit: (int) ($arguments['limit'] ?? ListRoutesAction::DEFAULT_LIMIT),
            application: self::readOptionalString(arguments: $arguments, key: 'application'),
        );

        return [
            'routes' => array_map(
                fn (ApplicationRoute $applicationRoute): array => $this->summarize(
                    applicationRoute: $applicationRoute,
                    isMultiApplication: $routeListResult->isMultiApplication,
                ),
                $routeListResult->applicationRoutes,
            ),
            'total' => $routeListResult->total,
            'truncated' => $routeListResult->truncated,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(ApplicationRoute $applicationRoute, bool $isMultiApplication): array
    {
        $route = $applicationRoute->route;

        return [
            ...$this->listApplication(applicationRoute: $applicationRoute, isMultiApplication: $isMultiApplication),
            'id' => $route->id(),
            'method' => $route->method(),
            'uri' => $route->uri->value,
            'name' => $route->name(),
            'required' => $route->schema->getRequiredProperties(),
            'hasExtractionError' => $route->schema->extractionError instanceof RulesExtractionError,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function listApplication(ApplicationRoute $applicationRoute, bool $isMultiApplication): array
    {
        if (! $isMultiApplication) {
            return [];
        }

        return ['application' => $applicationRoute->application];
    }
}
