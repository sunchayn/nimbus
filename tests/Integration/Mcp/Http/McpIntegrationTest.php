<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Http;

use Illuminate\Http\Middleware\TrustProxies;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Http\Controllers\McpController;
use Sunchayn\Nimbus\Mcp\Http\PsrHttpBridge;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\DataTransferObjects\EnvironmentData;
use Sunchayn\Nimbus\Modules\Config\Enums\EnvironmentSourceEnum;
use Sunchayn\Nimbus\NimbusServiceProvider;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusServiceProvider::class)]
#[CoversClass(McpController::class)]
#[CoversClass(PsrHttpBridge::class)]
class McpIntegrationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('nimbus.mcp.http', true);
    }

    public function test_it_answers_a_local_request(): void
    {
        // Act

        $response = $this->postJson(
            route('nimbus.mcp'),
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
            ['Accept' => 'application/json'],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('nimbus_list_routes');
    }

    public function test_it_answers_an_ipv6_loopback_request(): void
    {
        // Act

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '::1'])
            ->postJson(
                route('nimbus.mcp'),
                ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
                ['Accept' => 'application/json'],
            );

        // Assert

        $response->assertOk();
    }

    public function test_it_serves_the_tools_as_json_without_a_session(): void
    {
        // Act

        $response = $this->postJson(
            route('nimbus.mcp'),
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
            ['Accept' => 'application/json'],
        );

        // Assert

        $response->assertHeader('Content-Type', 'application/json');

        $response->assertHeaderMissing('Mcp-Session-Id');

        $this->assertContains(
            needle: 'nimbus_describe_route',
            haystack: array_column($response->json('result.tools'), 'name'),
        );
    }

    public function test_it_calls_a_tool(): void
    {
        // Arrange

        $activeApplicationResolverMock = $this->mock(ActiveApplicationResolver::class);

        // Anticipate

        $activeApplicationResolverMock
            ->shouldReceive('getEnvironments')
            ->andReturn(
                [
                    new EnvironmentData(
                        id: 'current',
                        name: 'Current host',
                        baseUrl: 'http://localhost',
                        enabled: true,
                        source: EnvironmentSourceEnum::Current,
                    ),
                ],
            );

        // Act

        $response = $this->postJson(
            route('nimbus.mcp'),
            $this->listEnvironmentsMessage(),
            ['Accept' => 'application/json'],
        );

        // Assert

        $activeApplicationResolverMock->shouldHaveReceived('getEnvironments')->once();

        $response->assertJsonPath(
            'result.structuredContent.environments.0.id',
            'current',
        );
    }

    public function test_it_answers_a_request_to_the_host_of_the_application(): void
    {
        // Arrange

        config()->set('app.url', 'http://nimbus.test');

        $path = route('nimbus.mcp', absolute: false);

        // Act

        $response = $this->postJson(
            "http://nimbus.test{$path}",
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
            ['Accept' => 'application/json'],
        );

        // Assert

        $response->assertOk();
    }

    public function test_it_only_allows_loopback_hosts_when_the_application_url_has_no_host(): void
    {
        // Arrange

        config()->set('app.url', 'not a url');

        $path = route('nimbus.mcp', absolute: false);

        // Act

        $loopback = $this->postJson(
            "http://localhost{$path}",
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
            ['Accept' => 'application/json'],
        );

        $other = $this->postJson(
            "http://nimbus.test{$path}",
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
        );

        // Assert

        $loopback->assertOk();

        $other->assertForbidden();
    }

    public function test_it_refuses_an_unknown_host(): void
    {
        // Arrange

        $activeApplicationResolverSpy = $this->spy(ActiveApplicationResolver::class);

        $path = route('nimbus.mcp', absolute: false);

        // Act

        $response = $this->postJson(
            "http://evil.example{$path}",
            $this->listEnvironmentsMessage(),
        );

        // Assert

        $response->assertForbidden();

        $activeApplicationResolverSpy->shouldNotHaveReceived('getEnvironments');
    }

    public function test_it_refuses_a_remote_request(): void
    {
        // Arrange

        $activeApplicationResolverSpy = $this->spy(ActiveApplicationResolver::class);

        // Act

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson(
                route('nimbus.mcp'),
                $this->listEnvironmentsMessage(),
            );

        // Assert

        $response->assertForbidden();

        $activeApplicationResolverSpy->shouldNotHaveReceived('getEnvironments');
    }

    public function test_it_refuses_a_remote_request_that_claims_a_local_address_in_a_forwarded_header(): void
    {
        // Arrange

        // Laravel 10 reads the trusted proxies from the config, the later versions from the middleware.
        if (method_exists(TrustProxies::class, 'at')) {
            TrustProxies::at('*');

            $this->beforeApplicationDestroyed(fn () => TrustProxies::flushState());
        } else {
            config()->set('trustedproxy.proxies', '*');
        }

        $activeApplicationResolverSpy = $this->spy(ActiveApplicationResolver::class);

        // Act

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson(
                route('nimbus.mcp'),
                $this->listEnvironmentsMessage(),
                ['X-Forwarded-For' => '127.0.0.1'],
            );

        // Assert

        $response->assertForbidden();

        $activeApplicationResolverSpy->shouldNotHaveReceived('getEnvironments');
    }

    public function test_it_integrates(): void
    {
        // Act

        $response = $this->postJson(
            route('nimbus.mcp'),
            $this->listEnvironmentsMessage(),
            ['Accept' => 'application/json'],
        );

        // Assert

        $response->assertJsonPath(
            'result.structuredContent.environments.0.id',
            'current',
        );
    }

    /*
     * Generators.
     */

    /**
     * @return array<string, mixed>
     */
    private function listEnvironmentsMessage(): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'nimbus_list_environments', 'arguments' => (object) []],
        ];
    }
}
