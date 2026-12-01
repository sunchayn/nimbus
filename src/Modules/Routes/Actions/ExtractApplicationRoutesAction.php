<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Routes\Actions;

use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Psr\Log\LoggerInterface;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Extractor\Services\Request\RequestSchemaExtractor;
use Sunchayn\Nimbus\Modules\Routes\Collections\ExtractedRoutesCollection;
use Sunchayn\Nimbus\Modules\Routes\DataTransferObjects\ExtractedRoute;
use Sunchayn\Nimbus\Modules\Routes\Factories\ExtractableRouteFactory;
use Sunchayn\Nimbus\Modules\Routes\Services\IgnoredRoutesService;
use Sunchayn\Nimbus\Modules\Routes\ValueObjects\Endpoint;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Throwable;

/**
 * Orchestrates the extraction of validation schemas from Laravel routes.
 *
 * Filters routes by prefix, excludes ignored routes, and transforms each
 * route into a structured configuration with extracted validation schemas.
 * A route that cannot be read stays in the list with an empty schema and its error.
 *
 * @final
 */
class ExtractApplicationRoutesAction
{
    public function __construct(
        protected RequestSchemaExtractor $schemaExtractor,
        protected ExtractableRouteFactory $routeFactory,
        protected IgnoredRoutesService $ignoredRoutesService,
        protected ActiveApplicationResolver $activeApplicationResolver,
        protected LoggerInterface $logger,
        protected ExtractRouteMetadataAction $extractRouteMetadataAction,
    ) {}

    /**
     * Processes application routes and extracts schemas.
     *
     * @param  array<int, Route>  $routes
     */
    public function execute(array $routes): ExtractedRoutesCollection
    {
        $prefix = $this->activeApplicationResolver->getRoutesPrefix();

        $configs = collect($routes)
            ->filter(function (Route $route) use ($prefix): bool {
                $uri = $route->uri();

                return str_starts_with($uri, $prefix) || str_starts_with($uri, '/'.$prefix);
            })
            ->when(
                $this->ignoredRoutesService->hasIgnoredRoutes(),
                fn (Collection $routes) => $routes->reject(fn (Route $route): bool => $this->ignoredRoutesService->isIgnored($route))
            )
            ->values()
            ->map(fn (Route $route): ExtractedRoute => $this->transformRoute($route));

        return ExtractedRoutesCollection::make($configs);
    }

    /**
     * Transforms a Laravel route into a RouteConfig with extracted schema.
     */
    protected function transformRoute(Route $route): ExtractedRoute
    {
        $schema = $this->extractSchema($route);

        $methods = array_values(Arr::where(
            $route->methods(),
            // We exclude the `HEAD` methods as they don't carry request bodies.
            fn (string $method): bool => $method !== 'HEAD',
        ));

        $endpoint = Endpoint::fromRaw(
            $route->uri(),
            routesPrefix: $this->activeApplicationResolver->getRoutesPrefix(),
            isVersioned: $this->activeApplicationResolver->isVersioned(),
        );

        $keywords = array_filter([
            $endpoint->value,
            $endpoint->getShortUri(),
            $route->getName(),
        ]);

        return new ExtractedRoute(
            uri: $endpoint,
            methods: $methods,
            schema: $schema,
            metadata: array_filter([
                'name' => $route->getName(),
                ...$this->extractRouteMetadataAction->execute($route),
            ]),
            keywords: $keywords,
        );
    }

    /**
     * A route that fails gets an empty schema that carries the error, so the other routes still load.
     */
    private function extractSchema(Route $route): Schema
    {
        try {
            // The factory returns null for closure-based or non-analysable routes.
            // The schema extractor handles null gracefully by returning Schema::empty().
            $extractableRoute = $this->routeFactory->fromLaravelRoute($route);

            return $this->schemaExtractor->extract($extractableRoute);
        } catch (Throwable $throwable) {
            $this->logger->error(
                $throwable->getMessage(),
                context: [
                    'route' => $route->uri(),
                    'trace' => $throwable->getTraceAsString(),
                ],
            );

            return new Schema(
                properties: [],
                extractionError: new RulesExtractionError($throwable),
            );
        }
    }
}
