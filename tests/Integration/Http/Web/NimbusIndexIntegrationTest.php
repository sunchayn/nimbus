<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Web;

use Generator;
use Illuminate\Foundation\Vite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Web\Controllers\NimbusIndexController;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\Enums\RoutesProcessingStrategyEnum;
use Sunchayn\Nimbus\Modules\Export\Services\ShareableLinkProcessorService;
use Sunchayn\Nimbus\Modules\Magic\Actions\DetectEphemeralRateLimiterAction;
use Sunchayn\Nimbus\Modules\Magic\Actions\ListActorsAction;
use Sunchayn\Nimbus\Modules\Routes\Actions\BuildCurrentUserAction;
use Sunchayn\Nimbus\Modules\Routes\Actions\BuildGlobalHeadersAction;
use Sunchayn\Nimbus\Modules\Routes\Actions\DisableThirdPartyUiAction;
use Sunchayn\Nimbus\Modules\Routes\Actions\IgnoreRouteErrorAction;
use Sunchayn\Nimbus\Modules\Routes\Services\IgnoredRoutesService;
use Sunchayn\Nimbus\Modules\Routes\Services\RoutesProcessors\Strategies\RoutesProcessorContract;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusIndexController::class)]
class NimbusIndexIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router
            ->post('/api/test', fn () => response()->json(['message' => 'success']))
            ->name('api.test');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The built assets are not present, so Vite renders nothing...
        $this->withoutVite();
    }

    #[DataProvider('indexRouteProvider')]
    public function test_it_loads_view_correctly(string $uri, ?string $applicationCookie = null, string $expectedApplicationKey = 'main'): void
    {
        // Arrange

        if ($applicationCookie) {
            $this->withCookie(ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME, $applicationCookie);
        }

        $viteSpy = $this->spy(Vite::class);
        $disableThirdPartyUiActionSpy = $this->spy(DisableThirdPartyUiAction::class);
        $ignoreRouteErrorActionSpy = $this->spy(IgnoreRouteErrorAction::class);
        $ignoredRoutesServiceSpy = $this->spy(IgnoredRoutesService::class);
        $buildGlobalHeadersActionMock = $this->mock(BuildGlobalHeadersAction::class);
        $buildCurrentUserActionMock = $this->mock(BuildCurrentUserAction::class);
        $listActorsActionMock = $this->mock(ListActorsAction::class);
        $detectEphemeralRateLimiterActionMock = $this->mock(DetectEphemeralRateLimiterAction::class);
        $routesProcessorContractMock = $this->mock(RoutesProcessorContract::class);
        $shareableLinkProcessorServiceSpy = $this->spy(ShareableLinkProcessorService::class);

        // Anticipate

        $routesProcessorContractMock
            ->shouldReceive('getName')
            ->andReturn(RoutesProcessingStrategyEnum::AutoDetect);

        $buildGlobalHeadersActionMock
            ->shouldReceive('execute')
            ->andReturn(['::global-headers::']);

        $buildCurrentUserActionMock
            ->shouldReceive('execute')
            ->andReturn(['::current-user::']);

        $listActorsActionMock
            ->shouldReceive('guards')
            ->andReturn(['::guard::']);

        $listActorsActionMock
            ->shouldReceive('tokenGuards')
            ->andReturn(['::token-guard::']);

        $detectEphemeralRateLimiterActionMock
            ->shouldReceive('execute')
            ->andReturn(true);

        // Act

        $response = $this->get(route('nimbus.index').$uri);

        // Assert

        $disableThirdPartyUiActionSpy->shouldHaveReceived('execute')->once();

        $ignoreRouteErrorActionSpy->shouldNotHaveReceived('execute');

        $ignoredRoutesServiceSpy->shouldNotHaveReceived('execute');

        $routesProcessorContractMock->shouldNotHaveReceived('process');

        $shareableLinkProcessorServiceSpy->shouldNotHaveReceived('process');

        $viteSpy
            ->shouldHaveReceived('useBuildDirectory')
            ->once()
            ->with('vendor/nimbus');

        $viteSpy
            ->shouldHaveReceived('useHotFile')
            ->once()
            ->with(dirname(__DIR__, 4).'/resources/dist/hot');

        $response->assertStatus(200);

        $response->assertViewIs('nimbus::app');

        $response->assertViewMissing('routes');

        $response->assertViewHas('primaryProcessorName', RoutesProcessingStrategyEnum::AutoDetect->value);

        $response->assertViewHas('headers', ['::global-headers::']);

        $response->assertViewHas('currentUser', ['::current-user::']);

        $response->assertViewHas('ephemeralRateLimiter', true);

        $response->assertViewHas('guards', ['::guard::']);

        $response->assertViewHas('defaultGuard', 'web');

        $response->assertViewHas('tokenGuards', ['::token-guard::']);

        $response->assertViewHas('sharedState', null);

        $response->assertViewHas('workspaceEnabled', false);

        $response->assertViewHas('environments', fn (array $environments): bool => $environments[0]['id'] === 'current'
            && $environments[0]['source'] === 'current');

        $response->assertSee('window.Nimbus', escape: false);

        $response->assertViewHas('activeApplicationResolver', function ($resolver) use ($expectedApplicationKey) {
            return $resolver->getActiveApplicationKey() === $expectedApplicationKey;
        });
    }

    public static function indexRouteProvider(): Generator
    {
        yield 'index route with default application' => [
            'uri' => '/',
            'applicationCookie' => null,
            'expectedApplicationKey' => 'main',
        ];

        yield 'index route with application from cookie' => [
            'uri' => '/',
            'applicationCookie' => 'other',
            'expectedApplicationKey' => 'other',
        ];

        yield 'index route with catch all parameter' => [
            'uri' => '/some/deep/path',
            'applicationCookie' => null,
            'expectedApplicationKey' => 'main',
        ];
    }

    public function test_it_ignores_routes(): void
    {
        // Arrange

        $ignoreData = urlencode(json_encode([
            'uri' => '/api/test',
            'methods' => ['POST'],
            'reason' => 'Test ignore',
        ]));

        $ignoreRouteErrorActionSpy = $this->spy(IgnoreRouteErrorAction::class);
        $disableThirdPartyUiActionSpy = $this->spy(DisableThirdPartyUiAction::class);
        $buildGlobalHeadersActionSpy = $this->spy(BuildGlobalHeadersAction::class);
        $buildCurrentUserActionSpy = $this->spy(BuildCurrentUserAction::class);
        $listActorsActionSpy = $this->spy(ListActorsAction::class);
        $detectEphemeralRateLimiterActionSpy = $this->spy(DetectEphemeralRateLimiterAction::class);

        // Act

        $response = $this->get(route('nimbus.index', ['ignore' => $ignoreData]));

        // Assert

        $ignoreRouteErrorActionSpy
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $givenIgnoreData) use ($ignoreData): bool {
                $this->assertSame(
                    expected: $ignoreData,
                    actual: $givenIgnoreData,
                );

                return true;
            });

        $disableThirdPartyUiActionSpy->shouldNotHaveReceived('execute');
        $buildGlobalHeadersActionSpy->shouldNotHaveReceived('execute');
        $buildCurrentUserActionSpy->shouldNotHaveReceived('execute');
        $listActorsActionSpy->shouldNotHaveReceived('guards');
        $detectEphemeralRateLimiterActionSpy->shouldNotHaveReceived('execute');

        $response
            ->assertStatus(302)
            ->assertRedirect('/nimbus');
    }

    public function test_it_tells_the_view_when_the_workspace_is_enabled(): void
    {
        // Arrange

        config()->set('nimbus.workspace.enabled', true);
        config()->set('nimbus.workspace.path', '.nimbus-index-test');

        // Anticipate

        $this->mockViewActions();

        // Act

        $response = $this->get(route('nimbus.index'));

        // Assert

        $response->assertViewHas('workspaceEnabled', true);
    }

    public function test_it_injects_the_application_name_when_display_is_enabled(): void
    {
        // Arrange

        config(['nimbus.display_app_name' => true, 'app.name' => 'Host Application']);

        // Anticipate

        $this->mockViewActions();

        // Act

        $response = $this->get(route('nimbus.index'));

        // Assert

        $response->assertStatus(200);

        // The name is embedded in the window.Nimbus config (Js::from output).
        $response->assertSee('Host Application', false);
    }

    public function test_it_does_not_inject_the_application_name_when_display_is_disabled(): void
    {
        // Arrange

        config(['nimbus.display_app_name' => false, 'app.name' => 'Host Application']);

        // Anticipate

        $this->mockViewActions();

        // Act

        $response = $this->get(route('nimbus.index'));

        // Assert

        $response->assertStatus(200);

        // The page title still uses the name, so only the window.Nimbus config is checked.
        $response->assertSee('\\u0022appName\\u0022:null', false);
    }

    public function test_it_redirects_to_new_application(): void
    {
        // Arrange

        $disableThirdPartyUiActionSpy = $this->spy(DisableThirdPartyUiAction::class);
        $ignoreRouteErrorActionSpy = $this->spy(IgnoreRouteErrorAction::class);
        $buildGlobalHeadersActionSpy = $this->spy(BuildGlobalHeadersAction::class);
        $buildCurrentUserActionSpy = $this->spy(BuildCurrentUserAction::class);
        $listActorsActionSpy = $this->spy(ListActorsAction::class);
        $detectEphemeralRateLimiterActionSpy = $this->spy(DetectEphemeralRateLimiterAction::class);

        $url = route('nimbus.index', ['application' => 'new-app']);

        // Act

        $response = $this->get($url);

        // Assert

        $disableThirdPartyUiActionSpy->shouldNotHaveReceived('execute');
        $ignoreRouteErrorActionSpy->shouldNotHaveReceived('execute');
        $buildGlobalHeadersActionSpy->shouldNotHaveReceived('execute');
        $buildCurrentUserActionSpy->shouldNotHaveReceived('execute');
        $listActorsActionSpy->shouldNotHaveReceived('guards');
        $detectEphemeralRateLimiterActionSpy->shouldNotHaveReceived('execute');

        $response->assertRedirect(route('nimbus.index').'?');

        $response->assertCookie(
            ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME,
            'new-app',
        );
    }

    public function test_it_processes_valid_shareable_link(): void
    {
        // Arrange

        $payload = [
            'method' => 'GET',
            'endpoint' => '/api/test',
            'headers' => [],
            'queryParameters' => [],
            'body' => [],
            'payloadType' => 'empty',
            'authorization' => ['type' => 'none'],
        ];

        $encoded = base64_encode(json_encode($payload)); // <- this is dummy payload, we are mocking the interaction.

        $shareableLinkProcessorServiceMock = $this->mock(ShareableLinkProcessorService::class);

        // Anticipate

        $this->mockViewActions();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('process')
            ->andReturnSelf();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('getTargetApplication')
            ->andReturnNull();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('toFrontendState')
            ->andReturn([
                'payload' => $payload,
                'routeExists' => true,
                'error' => null,
            ]);

        // Act

        $response = $this->get(route('nimbus.index', ['share' => $encoded]));

        // Assert

        $shareableLinkProcessorServiceMock
            ->shouldHaveReceived('process')
            ->once()
            ->with($encoded);

        $response->assertStatus(200);

        $response->assertViewHas('sharedState', [
            'payload' => $payload,
            'routeExists' => true,
            'error' => null,
        ]);
    }

    public function test_it_handles_shareable_link_with_error(): void
    {
        // Arrange

        $invalidPayload = 'invalid-base64-string';

        $shareableLinkProcessorServiceMock = $this->mock(ShareableLinkProcessorService::class);

        // Anticipate

        $this->mockViewActions();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('process')
            ->andReturnSelf();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('getTargetApplication')
            ->andReturnNull();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('toFrontendState')
            ->andReturn([
                'payload' => null,
                'routeExists' => false,
                'error' => 'Failed to decode base64 payload',
            ]);

        // Act

        $response = $this->get(route('nimbus.index', ['share' => $invalidPayload]));

        // Assert

        $shareableLinkProcessorServiceMock
            ->shouldHaveReceived('process')
            ->once()
            ->with($invalidPayload);

        $response->assertStatus(200);

        $response->assertViewHas('sharedState', function ($state) {
            return $state['error'] === 'Failed to decode base64 payload'
                && $state['routeExists'] === false
                && $state['payload'] === null;
        });
    }

    public function test_it_redirects_when_shareable_link_targets_different_application(): void
    {
        // Arrange

        $payload = [
            'method' => 'GET',
            'endpoint' => '/api/test',
            'headers' => [],
            'queryParameters' => [],
            'body' => [],
            'payloadType' => 'empty',
            'authorization' => ['type' => 'none'],
            'applicationKey' => 'other-app',
        ];

        $encoded = base64_encode(json_encode($payload)); // <- this is dummy payload, we are mocking the interaction.

        $disableThirdPartyUiActionSpy = $this->spy(DisableThirdPartyUiAction::class);
        $ignoreRouteErrorActionSpy = $this->spy(IgnoreRouteErrorAction::class);
        $buildGlobalHeadersActionSpy = $this->spy(BuildGlobalHeadersAction::class);
        $buildCurrentUserActionSpy = $this->spy(BuildCurrentUserAction::class);
        $listActorsActionSpy = $this->spy(ListActorsAction::class);
        $detectEphemeralRateLimiterActionSpy = $this->spy(DetectEphemeralRateLimiterAction::class);
        $shareableLinkProcessorServiceMock = $this->mock(ShareableLinkProcessorService::class);
        $activeApplicationResolverMock = $this->mock(ActiveApplicationResolver::class);
        $this->mock(RoutesProcessorContract::class);

        // Anticipate

        $activeApplicationResolverMock
            ->shouldReceive('getActiveApplicationKey')
            ->andReturn('main-app');

        $shareableLinkProcessorServiceMock
            ->shouldReceive('process')
            ->andReturnSelf();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('getTargetApplication')
            ->andReturn('other-app');

        // Act

        $response = $this->get(route('nimbus.index', ['share' => $encoded]));

        // Assert

        $shareableLinkProcessorServiceMock
            ->shouldHaveReceived('process')
            ->once()
            ->with($encoded);

        $disableThirdPartyUiActionSpy->shouldNotHaveReceived('execute');
        $ignoreRouteErrorActionSpy->shouldNotHaveReceived('execute');
        $buildGlobalHeadersActionSpy->shouldNotHaveReceived('execute');
        $buildCurrentUserActionSpy->shouldNotHaveReceived('execute');
        $listActorsActionSpy->shouldNotHaveReceived('guards');
        $detectEphemeralRateLimiterActionSpy->shouldNotHaveReceived('execute');

        $response->assertRedirect();

        $response->assertCookie(
            ActiveApplicationResolver::CURRENT_APPLICATION_COOKIE_NAME,
            'other-app',
        );
    }

    public function test_it_does_not_redirect_when_shareable_link_targets_same_application(): void
    {
        // Arrange

        $payload = [
            'method' => 'GET',
            'endpoint' => '/api/test',
            'headers' => [],
            'queryParameters' => [],
            'body' => [],
            'payloadType' => 'empty',
            'authorization' => ['type' => 'none'],
            'applicationKey' => 'main-app',
        ];

        $encoded = base64_encode(json_encode($payload));

        $shareableLinkProcessorServiceMock = $this->mock(ShareableLinkProcessorService::class);
        $activeApplicationResolverMock = $this->mock(ActiveApplicationResolver::class);
        $routesProcessorContractMock = $this->mock(RoutesProcessorContract::class);

        // Anticipate

        $this->mockViewActions();

        $activeApplicationResolverMock->shouldReceive('getActiveApplicationKey')->andReturn('main-app');
        $activeApplicationResolverMock->shouldReceive('isVersioned')->andReturn(false);
        $activeApplicationResolverMock->shouldReceive('getApiBaseUrl')->andReturn('http://localhost');
        $activeApplicationResolverMock->shouldReceive('getAuthGuard')->andReturn('web');
        $activeApplicationResolverMock->shouldReceive('getAvailableApplications')->andReturn('{}');
        $activeApplicationResolverMock->shouldReceive('showOperationId')->andReturn(false);
        $activeApplicationResolverMock->shouldReceive('getEnvironments')->andReturn([]);

        $shareableLinkProcessorServiceMock
            ->shouldReceive('process')
            ->andReturnSelf();

        $shareableLinkProcessorServiceMock
            ->shouldReceive('getTargetApplication')
            ->andReturn('main-app');

        $shareableLinkProcessorServiceMock
            ->shouldReceive('toFrontendState')
            ->andReturn([
                'payload' => $payload,
                'routeExists' => true,
                'error' => null,
            ]);

        $routesProcessorContractMock
            ->shouldReceive('getName')
            ->andReturn(RoutesProcessingStrategyEnum::AutoDetect);

        // Act

        $response = $this->get(route('nimbus.index', ['share' => $encoded]));

        // Assert

        $shareableLinkProcessorServiceMock
            ->shouldHaveReceived('process')
            ->once()
            ->with($encoded);

        $response->assertStatus(200);

        $response->assertViewIs('nimbus::app');

        $response->assertViewHas('sharedState', [
            'payload' => $payload,
            'routeExists' => true,
            'error' => null,
        ]);
    }

    #[DataProvider('basePathDataProvider')]
    public function test_it_calculates_base_path_correctly(string $appUrl, string $prefix, string $expectedBasePath): void
    {
        // Arrange

        config(['app.url' => $appUrl]);
        config(['nimbus.prefix' => $prefix]);

        // Anticipate

        $this->mockViewActions();

        // Act

        $response = $this->get(route('nimbus.index'));

        // Assert

        $response->assertStatus(200);

        // The window.Nimbus config escapes every slash with three backslashes...
        $escapedPath = str_replace('/', '\\\\\\/', $expectedBasePath);
        $response->assertSee($escapedPath, false);
    }

    public static function basePathDataProvider(): Generator
    {
        yield 'standard url and prefix' => [
            'appUrl' => 'http://localhost',
            'prefix' => 'nimbus',
            'expectedBasePath' => '/nimbus',
        ];

        yield 'app in subdirectory' => [
            'appUrl' => 'http://localhost/my-app',
            'prefix' => 'nimbus',
            'expectedBasePath' => '/my-app/nimbus',
        ];

        yield 'app in deeper subdirectory' => [
            'appUrl' => 'http://localhost/deep/path/app',
            'prefix' => 'nimbus',
            'expectedBasePath' => '/deep/path/app/nimbus',
        ];

        yield 'prefix with leading/trailing slashes' => [
            'appUrl' => 'http://localhost/my-app',
            'prefix' => '/nimbus/',
            'expectedBasePath' => '/my-app/nimbus',
        ];

        yield 'app url with trailing slash' => [
            'appUrl' => 'http://localhost/my-app/',
            'prefix' => 'nimbus',
            'expectedBasePath' => '/my-app/nimbus',
        ];
    }

    public function test_it_integrates(): void
    {
        // Act

        $response = $this->get(route('nimbus.index'));

        // Assert

        $response->assertStatus(200);

        $response->assertViewIs('nimbus::app');

        $response->assertViewHas(['headers', 'currentUser', 'primaryProcessorName']);
    }

    /*
     * Mocks.
     */

    /**
     * Stub the actions that feed the view.
     */
    private function mockViewActions(): void
    {
        $this->spy(DisableThirdPartyUiAction::class);
        $this->spy(IgnoreRouteErrorAction::class);

        $this->mock(BuildGlobalHeadersAction::class)
            ->shouldReceive('execute')
            ->andReturn([]);

        $this->mock(BuildCurrentUserAction::class)
            ->shouldReceive('execute')
            ->andReturnNull();

        $listActorsActionMock = $this->mock(ListActorsAction::class);
        $listActorsActionMock->shouldReceive('guards')->andReturn([]);
        $listActorsActionMock->shouldReceive('tokenGuards')->andReturn([]);

        $this->mock(DetectEphemeralRateLimiterAction::class)
            ->shouldReceive('execute')
            ->andReturn(false);
    }
}
