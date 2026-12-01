<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Middleware;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Middleware\RejectCrossSiteRequests;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Sunchayn\Nimbus\Modules\Magic\Toolbox\Actions\HashValueAction;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(RejectCrossSiteRequests::class)]
class RejectCrossSiteRequestsIntegrationTest extends TestCase
{
    /**
     * @param  array<string, string>  $parameters
     */
    #[DataProvider('protectedRoutesProvider')]
    public function test_it_rejects_a_cross_origin_form_post(string $routeName, array $parameters): void
    {
        // Arrange

        $this->flushHeaders();

        // Act

        $response = $this->post(
            uri: route($routeName),
            data: $parameters,
            headers: [
                'Origin' => 'https://evil.test',
                'Sec-Fetch-Site' => 'cross-site',
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
        );

        // Assert

        $response->assertForbidden();
    }

    public static function protectedRoutesProvider(): Generator
    {
        yield 'relay' => [
            'routeName' => 'nimbus.api.relay',
            'parameters' => [
                'method' => 'get',
                'endpoint' => 'http://localhost/up',
            ],
        ];

        yield 'workspace folders' => [
            'routeName' => 'nimbus.api.workspace.folders.store',
            'parameters' => [
                'folder' => 'users',
            ],
        ];

        yield 'toolbox hash' => [
            'routeName' => 'nimbus.api.toolbox.hash',
            'parameters' => [
                'value' => 'password',
            ],
        ];

        yield 'ignore route' => [
            'routeName' => 'nimbus.api.routes.ignore',
            'parameters' => [
                'ignore' => 'api/users|["GET"]',
            ],
        ];
    }

    public function test_it_rejects_the_client_header_sent_from_another_origin(): void
    {
        // Act

        $response = $this->postJson(
            uri: route('nimbus.api.toolbox.hash'),
            data: ['value' => 'password'],
            headers: ['Origin' => 'https://evil.test'],
        );

        // Assert

        $response->assertForbidden();
    }

    public function test_it_rejects_a_call_without_the_client_header(): void
    {
        // Arrange

        $this->flushHeaders();

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.hash'), ['value' => 'password']);

        // Assert

        $response->assertForbidden();
    }

    public function test_it_rejects_a_get_call_without_the_client_header(): void
    {
        // Arrange

        $this->flushHeaders();

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response->assertForbidden();
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('allowedHeadersProvider')]
    public function test_it_allows_a_call_with_the_client_header(array $headers): void
    {
        // Arrange

        $this->mock(HashValueAction::class)
            ->shouldReceive('execute')
            ->andReturn(['matches' => true, 'needs_rehash' => false]);

        // Act

        $response = $this->postJson(
            uri: route('nimbus.api.toolbox.hash'),
            data: ['value' => 'password', 'hash' => '::hash::'],
            headers: $headers,
        );

        // Assert

        $response->assertOk();
    }

    public static function allowedHeadersProvider(): Generator
    {
        yield 'no origin, as curl or the MCP process driver' => [
            'headers' => [],
        ];

        yield 'direct navigation' => [
            'headers' => [
                'Sec-Fetch-Site' => 'none',
            ],
        ];
    }

    public function test_it_allows_a_call_from_the_same_origin(): void
    {
        // Arrange

        $this->mock(HashValueAction::class)
            ->shouldReceive('execute')
            ->andReturn(['matches' => true, 'needs_rehash' => false]);

        // Act

        $response = $this->postJson(
            uri: route('nimbus.api.toolbox.hash'),
            data: ['value' => 'password', 'hash' => '::hash::'],
            headers: [
                'Origin' => url('/'),
                'Sec-Fetch-Site' => 'same-origin',
            ],
        );

        // Assert

        $response->assertOk();
    }

    public function test_it_names_the_client_header_in_the_enum(): void
    {
        // Assert

        $this->assertSame(
            expected: 'X-Nimbus-Client',
            actual: NimbusHeaderEnum::Client->value,
        );
    }
}
