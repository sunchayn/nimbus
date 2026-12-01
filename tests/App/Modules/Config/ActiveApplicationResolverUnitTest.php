<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Config;

use Generator;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\Enums\RoutesProcessingStrategyEnum;
use Sunchayn\Nimbus\Modules\Config\Exceptions\MisconfiguredValueException;
use Sunchayn\Nimbus\Modules\Magic\Injectors\ActorHeaderInjector;
use Sunchayn\Nimbus\Modules\Magic\Injectors\RememberMeCookieInjector;
use Sunchayn\Nimbus\Modules\Magic\Injectors\TymonJwtTokenInjector;

#[CoversClass(ActiveApplicationResolver::class)]
class ActiveApplicationResolverUnitTest extends TestCase
{
    private Repository|MockInterface $configMock;

    private Request|MockInterface $requestMock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configMock = Mockery::mock(Repository::class);
        $this->requestMock = Mockery::mock(Request::class);
    }

    public function test_it_throws_exception_if_no_applications_defined(): void
    {
        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn([]);

        $this->expectException(MisconfiguredValueException::class);
        $this->expectExceptionMessage('There are no applications defined.');

        // Act

        new ActiveApplicationResolver($this->configMock, $this->requestMock);
    }

    public function test_it_throws_exception_if_default_application_is_invalid(): void
    {
        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['p1' => []]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('invalid');

        $this->expectException(MisconfiguredValueException::class);
        $this->expectExceptionMessage("The default application `invalid` doesn't have a matching configuration.");

        // Act

        new ActiveApplicationResolver($this->configMock, $this->requestMock);
    }

    public function test_it_resolves_application_from_cookie(): void
    {
        // Arrange

        $applications = [
            'p1' => ['name' => 'Project 1'],
            'p2' => ['name' => 'Project 2'],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn($applications);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn('p2');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.p2', [])->andReturn($applications['p2']);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertEquals(
            expected: 'p2',
            actual: $resolver->getActiveApplicationKey(),
        );
    }

    public function test_it_falls_back_to_default_if_cookie_is_invalid(): void
    {
        // Arrange

        $applications = [
            'p1' => ['name' => 'Project 1'],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn($applications);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn('invalid');

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('p1');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.p1', [])->andReturn($applications['p1']);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertEquals(
            expected: 'p1',
            actual: $resolver->getActiveApplicationKey(),
        );
    }

    public function test_it_provides_specialized_getters_with_defaults(): void
    {
        // Arrange

        $applications = ['main' => []];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn($applications);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn([]);

        $this->configMock->shouldReceive('get')->with('nimbus.base_url')->andReturn(null);

        $this->requestMock->shouldReceive('getSchemeAndHttpHost')->andReturn('http://localhost');

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertFalse($resolver->isVersioned());

        $this->assertEquals(
            expected: 'http://localhost',
            actual: $resolver->getApiBaseUrl(),
        );

        $this->assertEquals(
            expected: 'api',
            actual: $resolver->getRoutesPrefix(),
        );

        $this->assertEquals(
            expected: 'web',
            actual: $resolver->getAuthGuard(),
        );

        $this->assertNull($resolver->getSpecialAuthInjector());

        $this->assertEquals(
            expected: [],
            actual: $resolver->getHeaders(),
        );
    }

    public function test_it_provides_specialized_getters_from_config(): void
    {
        // Arrange

        $config = [
            'routes' => [
                'versioned' => true,
                'prefix' => 'v1',
            ],
            'auth' => [
                'guard' => 'api',
                'special' => ['injector' => 'SomeInjector'],
            ],
            'headers' => ['X-Test' => 'value'],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        $this->configMock->shouldReceive('get')->with('nimbus.base_url')->andReturn('https://api.example.com');

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertTrue($resolver->isVersioned());

        $this->assertEquals(
            expected: 'https://api.example.com',
            actual: $resolver->getApiBaseUrl(),
        );

        $this->assertEquals(
            expected: 'v1',
            actual: $resolver->getRoutesPrefix(),
        );

        $this->assertEquals(
            expected: 'api',
            actual: $resolver->getAuthGuard(),
        );

        $this->assertEquals(
            expected: 'SomeInjector',
            actual: $resolver->getSpecialAuthInjector(),
        );

        $this->assertEquals(
            expected: ['X-Test' => 'value'],
            actual: $resolver->getHeaders(),
        );
    }

    public function test_it_returns_available_applications_as_json(): void
    {
        // Arrange

        $applications = [
            'p1' => ['name' => 'Project 1'],
            'p2' => [], // Should fallback to key if name missing
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn($applications);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('p1');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.p1', [])->andReturn($applications['p1']);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        $available = $resolver->getAvailableApplications();

        // Assert

        $this->assertJson($available);

        $this->assertEquals(
            expected: ['p1' => 'Project 1', 'p2' => 'p2'],
            actual: json_decode($available, true),
        );
    }

    public function test_it_reconciles_special_auth_injector_aliases(): void
    {
        // Arrange

        $config = [
            'auth' => [
                'special' => ['injector' => 'remember_me_cookie'],
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertEquals(
            expected: RememberMeCookieInjector::class,
            actual: $resolver->getSpecialAuthInjector(),
        );
    }

    public function test_it_reconciles_tymon_jwt_injector_alias(): void
    {
        // Arrange

        $config = [
            'auth' => [
                'special' => ['injector' => 'tymon_jwt'],
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertEquals(
            expected: TymonJwtTokenInjector::class,
            actual: $resolver->getSpecialAuthInjector(),
        );
    }

    public function test_it_reconciles_actor_header_injector_alias(): void
    {
        // Arrange

        $config = [
            'auth' => [
                'special' => ['injector' => 'actor_header'],
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertEquals(
            expected: ActorHeaderInjector::class,
            actual: $resolver->getSpecialAuthInjector(),
        );
    }

    public function test_it_reconciles_route_processing_strategy(): void
    {
        // Arrange

        $config = [
            'routes' => [
                'strategy' => 'auto_detect',
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertEquals(
            expected: RoutesProcessingStrategyEnum::AutoDetect,
            actual: $resolver->getRouteExtractionStrategy(),
        );
    }

    public function test_it_throws_exception_on_invalid_route_processing_strategy(): void
    {
        // Arrange

        $config = [
            'routes' => [
                'strategy' => 'invalid_strategy_name',
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        $this->expectException(MisconfiguredValueException::class);
        $this->expectExceptionMessage('The configured route processing strategy `invalid_strategy_name` is invalid.');

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        $resolver->getRouteExtractionStrategy();
    }

    public function test_it_returns_show_operation_id_and_openapi_files(): void
    {
        // Arrange

        $config = [
            'routes' => [
                'openapi' => [
                    'show_operation_id' => true,
                    'files' => ['v1' => '/path/to/v1.yaml'],
                ],
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertTrue($resolver->showOperationId());

        $this->assertEquals(
            expected: ['v1' => '/path/to/v1.yaml'],
            actual: $resolver->getOpenApiFiles(),
        );
    }

    public function test_it_returns_null_when_special_auth_injector_is_empty_or_non_string(): void
    {
        // Arrange

        $config = [
            'auth' => [
                'special' => ['injector' => ''],
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertNull($resolver->getSpecialAuthInjector());
    }

    public function test_it_returns_null_when_special_auth_injector_is_non_string(): void
    {
        // Arrange

        $config = [
            'auth' => [
                'special' => ['injector' => 123],
            ],
        ];

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['main' => $config]);

        $this->requestMock->shouldReceive('cookie')->with(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME)->andReturn(null);

        $this->configMock->shouldReceive('get')->with('nimbus.default_application')->andReturn('main');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.main', [])->andReturn($config);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Assert

        $this->assertNull($resolver->getSpecialAuthInjector());
    }

    public function test_it_lists_current_host_first_and_ignores_current_key(): void
    {
        // Arrange

        $resolver = $this->makeResolverWithEnvironments([
            'current' => ['name' => 'Fake', 'base_url' => 'https://fake.test', 'enabled' => true],
            'staging' => ['name' => 'Staging', 'base_url' => 'https://staging.test/', 'enabled' => true],
            'production' => ['name' => 'Production', 'base_url' => 'https://prod.test'],
        ], 'http://other.test', 'testing');

        // Act

        $environments = array_map(fn ($environment): array => $environment->toArray(), $resolver->getEnvironments());

        // Assert

        $this->assertSame(
            expected: [
                ['id' => 'current', 'name' => 'Current host', 'baseUrl' => 'http://localhost:8000', 'enabled' => true, 'source' => 'current', 'detected' => null],
                ['id' => 'staging', 'name' => 'Staging', 'baseUrl' => 'https://staging.test', 'enabled' => true, 'source' => 'config', 'detected' => null],
                ['id' => 'production', 'name' => 'Production', 'baseUrl' => 'https://prod.test', 'enabled' => false, 'source' => 'config', 'detected' => null],
            ],
            actual: $environments,
        );
    }

    public function test_it_allows_local_as_a_normal_config_key(): void
    {
        // Arrange

        $resolver = $this->makeResolverWithEnvironments([
            'local' => ['name' => 'Local', 'base_url' => 'https://local.test', 'enabled' => true],
        ], 'http://other.test', 'testing');

        // Act

        $environments = $resolver->getEnvironments();

        // Assert

        $this->assertSame(
            expected: ['current', 'local'],
            actual: array_map(fn ($environment): string => $environment->id, $environments),
        );
    }

    public function test_it_detects_the_current_host_by_app_url_host_and_port(): void
    {
        // Arrange

        $resolver = $this->makeResolverWithEnvironments([
            'staging' => ['name' => 'Staging', 'base_url' => 'https://staging.test', 'enabled' => true],
            'production' => ['name' => 'Production', 'base_url' => 'https://Prod.test:8443/api/', 'enabled' => true],
        ], 'http://prod.test:8443/app/', 'staging');

        // Act

        $environments = array_map(fn ($environment): array => $environment->toArray(), $resolver->getEnvironments());

        // Assert

        $this->assertSame(
            expected: ['current', 'staging'],
            actual: array_column($environments, 'id'),
        );

        $this->assertSame(
            expected: 'Production (current host)',
            actual: $environments[0]['name'],
        );

        $this->assertSame(
            expected: 'production',
            actual: $environments[0]['detected'],
        );
    }

    public function test_it_names_an_undetected_host_local_when_it_runs_locally(): void
    {
        // Arrange

        $resolver = $this->makeResolverWithEnvironments([], 'https://nimbus.example.com', 'local');

        // Act

        $environments = $resolver->getEnvironments();

        // Assert

        $this->assertSame(
            expected: 'Local',
            actual: $environments[0]->name,
        );

        $this->assertNull($environments[0]->detected);
    }

    public function test_it_names_an_undetected_remote_host_current_host(): void
    {
        // Arrange

        $resolver = $this->makeResolverWithEnvironments([], 'https://nimbus.example.com', 'testing');

        // Act

        $environments = $resolver->getEnvironments();

        // Assert

        $this->assertSame(
            expected: 'Current host',
            actual: $environments[0]->name,
        );
    }

    public function test_it_falls_back_to_app_env_when_no_url_matches(): void
    {
        // Arrange

        $resolver = $this->makeResolverWithEnvironments([
            'staging' => ['name' => 'Staging', 'base_url' => 'https://staging.test', 'enabled' => true],
            'production' => ['name' => 'Production', 'base_url' => 'https://prod.test', 'enabled' => true],
        ], 'http://other.test', 'Production');

        // Act

        $environments = array_map(fn ($environment): array => $environment->toArray(), $resolver->getEnvironments());

        // Assert

        $this->assertSame(
            expected: ['current', 'staging'],
            actual: array_column($environments, 'id'),
        );

        $this->assertSame(
            expected: 'Production (current host)',
            actual: $environments[0]['name'],
        );

        $this->assertSame(
            expected: 'production',
            actual: $environments[0]['detected'],
        );
    }

    #[DataProvider('invalidEnvironmentProvider')]
    public function test_it_throws_for_invalid_environment_base_url(array $environment): void
    {
        // Arrange

        // Anticipate

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['p1' => []]);

        $this->requestMock->shouldReceive('cookie')->andReturn('p1');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.p1', [])->andReturn([]);

        $this->configMock->shouldReceive('get')->with('nimbus.base_url')->andReturn(null);

        $this->requestMock->shouldReceive('getSchemeAndHttpHost')->andReturn('http://localhost');

        $this->configMock->shouldReceive('get')->with('nimbus.environments', [])->andReturn(['staging' => $environment]);

        $this->expectException(MisconfiguredValueException::class);
        $this->expectExceptionCode(MisconfiguredValueException::INVALID_ENVIRONMENT);

        // Act

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        $resolver->getEnvironments();
    }

    public static function invalidEnvironmentProvider(): Generator
    {
        yield 'missing base url' => [
            'environment' => ['name' => 'Staging'],
        ];

        yield 'relative base url' => [
            'environment' => ['name' => 'Staging', 'base_url' => '/api'],
        ];

        yield 'unsupported scheme' => [
            'environment' => ['name' => 'Staging', 'base_url' => 'ftp://staging.test'],
        ];
    }

    /*
     * Generators.
     */

    #[DataProvider('currentHostProvider')]
    public function test_it_tells_whether_an_endpoint_points_at_the_current_host(
        string $baseUrl,
        string $endpoint,
        bool $expected,
    ): void {
        // Arrange

        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['p1' => []]);

        $this->requestMock->shouldReceive('cookie')->andReturn('p1');

        $this->configMock->shouldReceive('get')->with('nimbus.applications.p1', [])->andReturn([]);

        $this->configMock->shouldReceive('get')->with('nimbus.base_url')->andReturn($baseUrl);

        $resolver = new ActiveApplicationResolver($this->configMock, $this->requestMock);

        // Act & Assert

        $this->assertSame($expected, $resolver->isCurrentHost($endpoint));
    }

    public static function currentHostProvider(): Generator
    {
        yield 'same host and port in another case' => [
            'baseUrl' => 'http://localhost:8001',
            'endpoint' => 'http://LOCALHOST:8001/api/users',
            'expected' => true,
        ];

        yield 'another port' => [
            'baseUrl' => 'http://localhost:8001',
            'endpoint' => 'http://localhost:8000/api/users',
            'expected' => false,
        ];

        yield 'the default port against a custom port' => [
            'baseUrl' => 'http://localhost:8001',
            'endpoint' => 'http://localhost/api/users',
            'expected' => false,
        ];

        yield 'a host that starts like the current host' => [
            'baseUrl' => 'http://localhost:8001',
            'endpoint' => 'http://localhost.evil.test:8001/api/users',
            'expected' => false,
        ];

        yield 'a relative endpoint' => [
            'baseUrl' => 'http://localhost:8001',
            'endpoint' => '/api/users',
            'expected' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $environments
     */
    private function makeResolverWithEnvironments(array $environments, ?string $appUrl, ?string $appEnv): ActiveApplicationResolver
    {
        $this->configMock->shouldReceive('get')->with('nimbus.applications', [])->andReturn(['p1' => []]);
        $this->requestMock->shouldReceive('cookie')->andReturn('p1');
        $this->configMock->shouldReceive('get')->with('nimbus.applications.p1', [])->andReturn([]);
        $this->configMock->shouldReceive('get')->with('nimbus.base_url')->andReturn('http://localhost:8000');
        $this->configMock->shouldReceive('get')->with('nimbus.environments', [])->andReturn($environments);
        $this->configMock->shouldReceive('get')->with('app.url')->andReturn($appUrl);
        $this->configMock->shouldReceive('get')->with('app.env')->andReturn($appEnv);

        return new ActiveApplicationResolver($this->configMock, $this->requestMock);
    }
}
