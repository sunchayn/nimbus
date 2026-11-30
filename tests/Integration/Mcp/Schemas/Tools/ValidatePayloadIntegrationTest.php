<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Schemas\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Schemas\Tools\ValidatePayloadTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ValidatePayloadAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\PayloadValidationResult;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\RegistersUsersRoutes;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ValidatePayloadTool::class)]
class ValidatePayloadIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use RegistersUsersRoutes;

    public function test_it_passes_the_route_and_the_body_to_the_action(): void
    {
        // Arrange

        $validatePayloadActionMock = $this->mock(ValidatePayloadAction::class);

        // Anticipate

        $validatePayloadActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new PayloadValidationResult(
                    route: 'POST api/users',
                    errors: [],
                ),
            );

        // Act

        $this->callTool(
            name: 'nimbus_validate_payload',
            arguments: [
                'route' => 'POST api/users',
                'body' => [
                    'name' => 'Ada',
                ],
            ],
        );

        // Assert

        $validatePayloadActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $route, array $body): bool {
                $this->assertSame(
                    expected: 'POST api/users',
                    actual: $route,
                );

                $this->assertSame(
                    expected: ['name' => 'Ada'],
                    actual: $body,
                );

                return true;
            });
    }

    public function test_it_returns_the_validation_result(): void
    {
        // Arrange

        $validatePayloadActionMock = $this->mock(ValidatePayloadAction::class);

        // Anticipate

        $validatePayloadActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new PayloadValidationResult(
                    route: 'POST api/users',
                    errors: [
                        [
                            'path' => 'email',
                            'rule' => 'required',
                            'message' => 'The email is required.',
                        ],
                    ],
                ),
            );

        // Act

        $response = $this->callTool(
            name: 'nimbus_validate_payload',
            arguments: [
                'route' => 'POST api/users',
                'body' => [
                    'name' => 'Ada',
                ],
            ],
        );

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: [
                'route' => 'POST api/users',
                'valid' => false,
                'errors' => [
                    [
                        'path' => 'email',
                        'rule' => 'required',
                        'message' => 'The email is required.',
                    ],
                ],
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_reports_a_failure_as_an_error(): void
    {
        // Arrange

        $validatePayloadActionMock = $this->mock(ValidatePayloadAction::class);

        $routeNotFoundException = McpToolException::becauseRouteIsNotFound(
            reference: 'GET nowhere',
            suggestions: [],
        );

        // Anticipate

        $validatePayloadActionMock
            ->shouldReceive('execute')
            ->andThrow($routeNotFoundException);

        // Act

        $response = $this->callTool(
            name: 'nimbus_validate_payload',
            arguments: [
                'route' => 'GET nowhere',
                'body' => [
                    'name' => 'Ada',
                ],
            ],
        );

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('ROUTE_NOT_FOUND');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->registerUsersRoutes();

        // Act

        $response = $this->callTool(
            name: 'nimbus_validate_payload',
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
            ->assertSee('email');

        $this->assertFalse($response->structuredContent()['valid']);
    }
}
