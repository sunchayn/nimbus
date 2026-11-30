<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Relay\Tools;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Relay\Tools\RunRequestTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\RunSavedRequestAction;
use Sunchayn\Nimbus\Modules\Mcp\Actions\SendRequestAction;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\SavedRequest;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryBasePath;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(RunRequestTool::class)]
class RunRequestIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use UsesTemporaryBasePath;
    use UsesTemporaryWorkspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryBasePath();

        $this->enableWorkspace();
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();

        parent::tearDown();
    }

    public function test_it_passes_the_variables_to_the_run_saved_request_action(): void
    {
        // Arrange

        $runSavedRequestActionMock = $this->mock(RunSavedRequestAction::class);

        // Anticipate

        $runSavedRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                [
                    'status' => 201,
                ],
            );

        // Act

        $this->callTool(
            name: 'nimbus_run_request',
            arguments: [
                'saved_request_id' => 'create-user.request.json',
                'variables' => [
                    'id' => 7,
                    'name' => 'Ada',
                ],
            ],
        );

        // Assert

        $runSavedRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $savedRequestId, array $variables): bool {
                $this->assertSame(
                    expected: 'create-user.request.json',
                    actual: $savedRequestId,
                );

                $this->assertSame(
                    expected: ['id' => 7, 'name' => 'Ada'],
                    actual: $variables,
                );

                return true;
            });
    }

    public function test_it_returns_the_result_of_the_run(): void
    {
        // Arrange

        $runSavedRequestActionMock = $this->mock(RunSavedRequestAction::class);

        // Anticipate

        $runSavedRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                [
                    'status' => 201,
                ],
            );

        // Act

        $response = $this->callTool(
            name: 'nimbus_run_request',
            arguments: [
                'saved_request_id' => 'create-user.request.json',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('201');
    }

    public function test_it_asks_for_missing_variables(): void
    {
        // Arrange

        $runSavedRequestActionMock = $this->mock(RunSavedRequestAction::class);

        $missingVariablesException = McpToolException::becauseInputIsInvalid(
            message: 'The saved request needs values for id.',
            hint: 'Pass them in `variables`.',
        );

        // Anticipate

        $runSavedRequestActionMock
            ->shouldReceive('execute')
            ->andThrow($missingVariablesException);

        // Act

        $response = $this->callTool(
            name: 'nimbus_run_request',
            arguments: [
                'saved_request_id' => 'show-user.request.json',
            ],
        );

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('id');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        RateLimiter::clear(SendRequestAction::RATE_LIMIT_KEY);

        $savedRequest = SavedRequest::fromArray([
            'id' => 'request-1',
            'name' => 'Create user',
            'method' => 'POST',
            'endpoint' => '/api/users/{{id}}',
            'body' => [
                'type' => 'json',
                'content' => '{ "name": "{{name}}" }',
            ],
        ]);

        $this->saveRequest(
            savedRequest: $savedRequest,
            hash: null,
        );

        config()->set('nimbus.mcp.driver', 'http');

        Http::fake([
            '*' => Http::response(['id' => 'created-user'], 201),
        ]);

        // Act

        $response = $this->callTool(
            name: 'nimbus_run_request',
            arguments: [
                'saved_request_id' => 'request-1',
                'variables' => [
                    'id' => 7,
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
                needle: '/api/users/7',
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
