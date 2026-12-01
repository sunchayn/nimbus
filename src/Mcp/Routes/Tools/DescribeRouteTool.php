<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Mcp\Routes\Tools;

use Mcp\Schema\Tool;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\DescribeRouteAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationRoute;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;

class DescribeRouteTool extends NimbusTool
{
    public function __construct(
        private readonly DescribeRouteAction $describeRouteAction,
    ) {}

    public function definition(): Tool
    {
        return self::defineTool(
            name: 'nimbus_describe_route',
            description: 'Returns the request body schema of a route, its required fields, and any extraction error.',
            properties: [
                'route' => self::stringProperty('A route id from nimbus_list_routes, or a route name.'),
                'application' => self::applicationProperty(),
            ],
            required: ['route'],
            annotations: self::readOnly(),
        );
    }

    protected function handle(array $arguments): array
    {
        $routeDescriptionResult = $this->describeRouteAction->execute(
            route: (string) $arguments['route'],
            application: self::readOptionalString(arguments: $arguments, key: 'application'),
        );

        $applicationRoute = $routeDescriptionResult->applicationRoute;

        $extractedRoute = $applicationRoute->route;

        $schema = $extractedRoute->schema;

        return [
            ...$this->listApplication(
                applicationRoute: $applicationRoute,
                isMultiApplication: $routeDescriptionResult->isMultiApplication,
            ),
            'id' => $extractedRoute->id(),
            'method' => $extractedRoute->method(),
            'uri' => $extractedRoute->uri->value,
            'name' => $extractedRoute->name(),
            'required' => $schema->getRequiredProperties(),
            'generatedHeaders' => $routeDescriptionResult->generatedHeaders,
            'schema' => $schema->toJsonSchema(),
            'extractionError' => $this->describeExtractionError(error: $schema->extractionError),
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

    private function describeExtractionError(?RulesExtractionError $error): ?string
    {
        if (! $error instanceof RulesExtractionError) {
            return null;
        }

        return html_entity_decode(strip_tags($error->toHtml()), ENT_QUOTES | ENT_HTML5);
    }
}
