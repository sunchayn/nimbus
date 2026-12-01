<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Routes\Actions;

use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as RouteFacade;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Routes\Actions\ExtractApplicationRoutesAction;
use Sunchayn\Nimbus\Modules\Routes\DataTransferObjects\ExtractedRoute;
use Sunchayn\Nimbus\Modules\Routes\ValueObjects\Endpoint;
use Sunchayn\Nimbus\Tests\App\Modules\Routes\Actions\Stubs\ExtractionErrorsControllerStub;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ExtractApplicationRoutesAction::class)]
class ExtractApplicationRoutesActionExtractionErrorsFunctionalTest extends TestCase
{
    #[DataProvider('routesThatCannotBeReadProvider')]
    public function test_a_route_that_cannot_be_read_keeps_its_error_and_the_other_routes_load(
        string $uri,
        string $expectedMessage,
        bool $expectsEmptySchema,
    ): void {
        // Act

        $routes = $this->extractRoutes();

        // Assert

        $broken = $this->findRoute($routes, $uri);

        $this->assertSame($expectsEmptySchema, $broken->schema->isEmpty());
        $this->assertNotNull($broken->schema->extractionError);
        $this->assertStringContainsString($expectedMessage, $broken->schema->extractionError->toHtml());

        $this->assertNull($this->findRoute($routes, 'api/plain')->schema->extractionError);
    }

    public static function routesThatCannotBeReadProvider(): Generator
    {
        yield 'missing controller class' => [
            'uri' => 'api/ghost-class',
            'expectedMessage' => 'GhostController',
            'expectsEmptySchema' => true,
        ];

        yield 'missing controller method' => [
            'uri' => 'api/ghost-method',
            'expectedMessage' => ExtractionErrorsControllerStub::class,
            'expectsEmptySchema' => true,
        ];

        yield 'api resource on a controller without its methods' => [
            'uri' => 'api/resources',
            'expectedMessage' => ExtractionErrorsControllerStub::class,
            'expectsEmptySchema' => true,
        ];

        // The rules of these two requests are still read from the source.
        yield 'abstract form request' => [
            'uri' => 'api/abstract-request',
            'expectedMessage' => 'abstract',
            'expectsEmptySchema' => false,
        ];

        yield 'form request with required constructor arguments' => [
            'uri' => 'api/constructor-request',
            'expectedMessage' => 'Too few arguments',
            'expectsEmptySchema' => false,
        ];
    }

    public function test_it_reports_the_error_of_rules_that_throw_when_the_static_fallback_finds_no_rules(): void
    {
        // Act

        $route = $this->findRoute($this->extractRoutes(), 'api/throwing-request');

        // Assert

        $this->assertTrue($route->schema->isEmpty());
        $this->assertNotNull($route->schema->extractionError);
        $this->assertStringContainsString('The rules need a context.', $route->schema->extractionError->toHtml());
    }

    public function test_it_lists_the_methods_of_a_route_without_gaps(): void
    {
        // Act

        $route = $this->findRoute($this->extractRoutes(), 'api/any');

        // Assert

        $this->assertTrue(array_is_list($route->methods));
        $this->assertNotContains('HEAD', $route->methods);
        $this->assertContains('POST', $route->methods);
    }

    public function test_it_names_the_folder_of_a_fallback_route(): void
    {
        // Act

        $route = $this->findRoute($this->extractRoutes(), 'api/{fallbackPlaceholder}');

        // Assert

        $this->assertSame(Endpoint::FALLBACK_RESOURCE, $route->uri->resource);
        $this->assertSame('/{fallbackPlaceholder}', $route->uri->getShortUri());
    }

    public function test_it_removes_the_prefix_from_the_short_uri_of_a_route_with_constraints(): void
    {
        // Act

        $route = $this->findRoute($this->extractRoutes(), 'api/a/{b}');

        // Assert

        $this->assertSame('/a/{b}', $route->uri->getShortUri());
        $this->assertSame('a', $route->uri->resource);
    }

    public function test_it_puts_the_domain_of_a_route_in_its_metadata(): void
    {
        // Act

        $routes = $this->extractRoutes();

        // Assert

        $this->assertSame(
            '{tenant}.example.test',
            $this->findRoute($routes, 'api/domain')->metadata['domain'],
        );

        $this->assertArrayNotHasKey('domain', $this->findRoute($routes, 'api/plain')->metadata);
    }

    public function test_a_failure_that_is_not_about_one_route_still_fails_the_list(): void
    {
        // Anticipate

        $this->mock(ActiveApplicationResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getRoutesPrefix')->andThrow(new RuntimeException('The configuration is invalid.'));
        });

        $this->expectExceptionMessage('The configuration is invalid.');

        // Act

        $this->extractRoutes();
    }

    /*
     * Helpers.
     */

    /**
     * @return Collection<array-key, ExtractedRoute>
     */
    private function extractRoutes(): Collection
    {
        return resolve(ExtractApplicationRoutesAction::class)->execute(
            RouteFacade::getRoutes()->getRoutes(),
        );
    }

    /**
     * @param  Collection<array-key, ExtractedRoute>  $routes
     */
    private function findRoute(Collection $routes, string $uri): ExtractedRoute
    {
        $route = $routes->first(fn (ExtractedRoute $route): bool => $route->uri->value === $uri);

        $this->assertNotNull($route, "The route {$uri} is missing from the list.");

        return $route;
    }

    /*
     * Routing.
     */

    protected function defineRoutes($router): void
    {
        $controller = ExtractionErrorsControllerStub::class;

        $router->prefix('api')->group(function () use ($router, $controller): void {
            $router->get('plain', [$controller, 'plain']);
            $router->get('ghost-class', ['Sunchayn\Nimbus\Tests\Ghost\GhostController', 'index']);
            $router->get('ghost-method', [$controller, 'missing']);
            $router->apiResource('resources', $controller);
            $router->post('abstract-request', [$controller, 'abstractRequest']);
            $router->post('constructor-request', [$controller, 'constructorRequest']);
            $router->post('throwing-request', [$controller, 'throwingRequest']);
            $router->any('any', [$controller, 'plain']);
            $router->fallback([$controller, 'plain']);
            $router->get('a/{b}', [$controller, 'plain'])->where('b', '[0-9]+');
            $router->get('domain', [$controller, 'plain'])->domain('{tenant}.example.test');
        });
    }
}
