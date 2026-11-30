<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Relay\Tools;

use Generator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Mcp\Relay\Tools\SendRequestTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\SendRequestAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\SendRequestData;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\RegistersUsersRoutes;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryBasePath;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SendRequestTool::class)]
class SendRequestIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use RegistersUsersRoutes;
    use UsesTemporaryBasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryBasePath();
    }

    public function test_it_passes_the_request_options_to_the_action(): void
    {
        // Arrange

        $sendRequestActionMock = $this->mock(SendRequestAction::class);

        // Anticipate

        $sendRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                [
                    'sentRequestId' => 'run-1',
                    'status' => 201,
                ],
            );

        // Act

        $this->callTool(
            name: 'nimbus_send_request',
            arguments: [
                'route' => 'PUT api/posts/{post}',
                'params' => [
                    'post' => 7,
                ],
                'query' => [
                    'draft' => '1',
                ],
                'headers' => [
                    'Accept' => 'application/json',
                ],
                'body' => [
                    'title' => 'Hello',
                ],
                'actor' => '5',
            ],
        );

        // Assert

        $sendRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (SendRequestData $data): bool {
                $this->assertSame(
                    expected: 'PUT api/posts/{post}',
                    actual: $data->route,
                );

                $this->assertSame(
                    expected: ['post' => 7],
                    actual: $data->params,
                );

                $this->assertSame(
                    expected: ['draft' => '1'],
                    actual: $data->query,
                );

                $this->assertSame(
                    expected: ['Accept' => 'application/json'],
                    actual: $data->headers,
                );

                $this->assertSame(
                    expected: ['title' => 'Hello'],
                    actual: $data->body,
                );

                $this->assertSame(
                    expected: '5',
                    actual: $data->actor,
                );

                $this->assertSame(
                    expected: 'current',
                    actual: $data->environment,
                );

                return true;
            });
    }

    public function test_it_passes_a_raw_method_and_uri_to_the_action(): void
    {
        // Arrange

        $sendRequestActionMock = $this->mock(SendRequestAction::class);

        // Anticipate

        $sendRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                [
                    'sentRequestId' => 'run-1',
                    'status' => 200,
                ],
            );

        // Act

        $this->callTool(
            name: 'nimbus_send_request',
            arguments: [
                'method' => 'GET',
                'uri' => '/api/users',
                'environment' => 'staging',
            ],
        );

        // Assert

        $sendRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (SendRequestData $data): bool {
                $this->assertNull($data->route);

                $this->assertSame(
                    expected: 'GET',
                    actual: $data->method,
                );

                $this->assertSame(
                    expected: '/api/users',
                    actual: $data->uri,
                );

                $this->assertSame(
                    expected: 'staging',
                    actual: $data->environment,
                );

                return true;
            });
    }

    /**
     * @param  array<string, mixed>|string  $body
     */
    #[DataProvider('bodies')]
    public function test_it_passes_the_body_to_the_action_as_given(array|string $body): void
    {
        // Arrange

        $sendRequestActionMock = $this->mock(SendRequestAction::class);

        // Anticipate

        $sendRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                [
                    'sentRequestId' => 'run-1',
                    'status' => 200,
                ],
            );

        // Act

        $response = $this->callTool(
            name: 'nimbus_send_request',
            arguments: [
                'route' => 'POST api/users',
                'body' => $body,
            ],
        );

        // Assert

        $response->assertOk();

        $sendRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (SendRequestData $data) use ($body): bool {
                $this->assertSame(
                    expected: $body,
                    actual: $data->body,
                );

                return true;
            });
    }

    public static function bodies(): Generator
    {
        yield 'a string body' => [
            'body' => 'plain text payload',
        ];

        yield 'an object body' => [
            'body' => ['name' => 'Ada'],
        ];
    }

    public function test_it_returns_the_response_of_the_application(): void
    {
        // Arrange

        $sendRequestActionMock = $this->mock(SendRequestAction::class);

        // Anticipate

        $sendRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                [
                    'sentRequestId' => 'run-1',
                    'status' => 201,
                    'body' => [
                        'id' => 'created-user',
                    ],
                ],
            );

        // Act

        $response = $this->callTool(
            name: 'nimbus_send_request',
            arguments: [
                'route' => 'POST api/users',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('created-user');
    }

    public function test_it_reports_a_failure_as_an_error(): void
    {
        // Arrange

        $sendRequestActionMock = $this->mock(SendRequestAction::class);

        // Anticipate

        $sendRequestActionMock
            ->shouldReceive('execute')
            ->andThrow(McpToolException::becauseRateIsLimited(seconds: 30));

        // Act

        $response = $this->callTool(
            name: 'nimbus_send_request',
            arguments: [
                'route' => 'POST api/users',
            ],
        );

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('RATE_LIMITED');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        RateLimiter::clear(SendRequestAction::RATE_LIMIT_KEY);

        $this->registerUsersRoutes();

        config()->set('nimbus.mcp.driver', 'http');

        Http::fake([
            '*' => Http::response(['id' => 'created-user'], 201),
        ]);

        // Act

        $response = $this->callTool(
            name: 'nimbus_send_request',
            arguments: [
                'route' => 'POST api/users',
                'body' => [
                    'name' => 'Ada',
                ],
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('created-user');

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(
                expected: 'POST',
                actual: $request->method(),
            );

            $this->assertStringContainsString(
                needle: '/api/users',
                haystack: $request->url(),
            );

            $this->assertSame(
                expected: ['name' => 'Ada'],
                actual: $request->data(),
            );

            return true;
        });
    }
}
