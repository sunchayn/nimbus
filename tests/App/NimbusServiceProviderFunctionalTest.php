<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App;

use Generator;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Events\RouteMatched;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\Enums\RoutesProcessingStrategyEnum;
use Sunchayn\Nimbus\Modules\Mcp\Contracts\RequestExecutor;
use Sunchayn\Nimbus\Modules\Mcp\Services\Executors\HttpRequestExecutor;
use Sunchayn\Nimbus\Modules\Mcp\Services\Executors\ProcessRequestExecutor;
use Sunchayn\Nimbus\Modules\Routes\Services\IgnoredRoutesService;
use Sunchayn\Nimbus\Modules\Routes\Services\RoutesProcessors\Strategies\AutoDetectRoutesProcessor;
use Sunchayn\Nimbus\Modules\Routes\Services\RoutesProcessors\Strategies\OpenAPISchemaRoutesProcessor;
use Sunchayn\Nimbus\Modules\Routes\Services\RoutesProcessors\Strategies\RoutesProcessorContract;
use Sunchayn\Nimbus\NimbusServiceProvider;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusServiceProvider::class)]
class NimbusServiceProviderFunctionalTest extends TestCase
{
    public function test_it_registers_package_when_enabled(): void
    {
        // Act & Assert

        $this->assertTrue($this->app->bound(IgnoredRoutesService::class));

        $this->assertTrue($this->app->bound(RoutesProcessorContract::class));
    }

    public function test_it_does_not_register_services_when_disabled(): void
    {
        // Arrange

        $app = new Application(__DIR__);

        $app['env'] = 'production';

        $app['config'] = new Repository([
            'nimbus' => ['allowed_envs' => ['local']],
        ]);

        $provider = new NimbusServiceProvider($app);

        // Act

        $provider->register();
        $provider->boot();

        // Assert

        $this->assertFalse($app->bound(IgnoredRoutesService::class));

        $this->assertFalse($app->bound(RoutesProcessorContract::class));

        $this->assertFalse($app['events']->hasListeners(RouteMatched::class));
    }

    public function test_it_is_disabled_outside_local_when_the_app_has_no_override(): void
    {
        // Arrange

        $app = new Application(__DIR__);

        $app['env'] = 'testing';

        $app['config'] = new Repository;

        $provider = new NimbusServiceProvider($app);

        // Act

        $provider->register();
        $provider->boot();

        // Assert

        $this->assertSame(['local'], $app['config']->get('nimbus.allowed_envs'));

        $this->assertFalse($app->bound(IgnoredRoutesService::class));
    }

    public function test_it_is_enabled_in_local_when_the_app_has_no_override(): void
    {
        // Arrange

        $app = new Application(__DIR__);

        $app['env'] = 'local';

        $app['config'] = new Repository;

        $provider = new NimbusServiceProvider($app);

        // Act

        $provider->register();

        // Assert

        $this->assertTrue($app->bound(IgnoredRoutesService::class));
    }

    public function test_it_listens_for_matched_routes_when_enabled(): void
    {
        // Act & Assert

        $this->assertTrue($this->app['events']->hasListeners(RouteMatched::class));
    }

    public function test_it_binds_auto_detect_routes_processor_by_default(): void
    {
        // Arrange

        $this->app['config']->set('nimbus.routes.processing_strategy', 'auto_detect');

        // Act

        $processor = resolve(RoutesProcessorContract::class);

        // Assert

        $this->assertInstanceOf(
            expected: AutoDetectRoutesProcessor::class,
            actual: $processor,
        );
    }

    public function test_it_binds_openapi_routes_processor_when_configured(): void
    {
        // Arrange

        $activeApplicationResolverMock = $this->mock(ActiveApplicationResolver::class);

        // Anticipate

        // The binding closure reads the strategy from the resolver...
        $activeApplicationResolverMock
            ->shouldReceive('getRouteExtractionStrategy')
            ->andReturn(RoutesProcessingStrategyEnum::OpenAPI);

        // Act

        $processor = resolve(RoutesProcessorContract::class);

        // Assert

        $this->assertInstanceOf(
            expected: OpenAPISchemaRoutesProcessor::class,
            actual: $processor,
        );
    }

    /**
     * @param  class-string<RequestExecutor>  $executor
     */
    #[DataProvider('mcpDrivers')]
    public function test_it_binds_the_request_executor_of_the_configured_mcp_driver(?string $driver, string $executor): void
    {
        // Arrange

        $this->app['config']->set('nimbus.mcp.driver', $driver);

        // Act

        $requestExecutor = resolve(RequestExecutor::class);

        // Assert

        $this->assertInstanceOf(
            expected: $executor,
            actual: $requestExecutor,
        );
    }

    public static function mcpDrivers(): Generator
    {
        yield 'process driver' => [
            'driver' => 'process',
            'executor' => ProcessRequestExecutor::class,
        ];

        yield 'http driver' => [
            'driver' => 'http',
            'executor' => HttpRequestExecutor::class,
        ];

        yield 'unknown driver falls back to process' => [
            'driver' => 'unknown',
            'executor' => ProcessRequestExecutor::class,
        ];
    }
}
