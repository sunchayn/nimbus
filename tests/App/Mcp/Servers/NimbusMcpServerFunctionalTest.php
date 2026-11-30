<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Mcp\Servers;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Mcp\Servers\NimbusMcpServer;
use Sunchayn\Nimbus\Modules\Config\Exceptions\MisconfiguredValueException;
use Sunchayn\Nimbus\Modules\Mcp\Actions\DescribeRouteAction;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Routes\Exceptions\RouteNotFoundException;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusMcpServer::class)]
#[CoversClass(NimbusTool::class)]
class NimbusMcpServerFunctionalTest extends TestCase
{
    use InteractsWithMcpServer;

    private const READ_TOOLS = [
        'nimbus_list_routes',
        'nimbus_describe_route',
        'nimbus_build_payload',
        'nimbus_validate_payload',
        'nimbus_decrypt_value',
        'nimbus_list_applications',
        'nimbus_list_environments',
        'nimbus_list_saved_requests',
    ];

    private const SEND_TOOLS = [
        'nimbus_send_request',
        'nimbus_explain_response',
        'nimbus_run_request',
    ];

    /**
     * @param  list<string>  $registered
     * @param  list<string>  $notRegistered
     */
    #[DataProvider('levels')]
    public function test_it_registers_the_tools_up_to_the_configured_level(
        string $level,
        array $registered,
        array $notRegistered,
    ): void {
        // Arrange

        config()->set('nimbus.mcp.level', $level);

        // Act

        $tools = $this->listTools();

        // Assert

        $tools->assertRegistered($registered);

        foreach ($notRegistered as $name) {
            $tools->assertNotRegistered($name);
        }
    }

    public static function levels(): Generator
    {
        yield 'read level' => [
            'level' => 'read',
            'registered' => self::READ_TOOLS,
            'notRegistered' => [...self::SEND_TOOLS, 'nimbus_save_request'],
        ];

        yield 'send level' => [
            'level' => 'send',
            'registered' => [...self::READ_TOOLS, ...self::SEND_TOOLS],
            'notRegistered' => ['nimbus_save_request'],
        ];

        yield 'write level' => [
            'level' => 'write',
            'registered' => [...self::READ_TOOLS, ...self::SEND_TOOLS, 'nimbus_save_request'],
            'notRegistered' => [],
        ];

        yield 'unknown level falls back to read' => [
            'level' => 'unknown',
            'registered' => self::READ_TOOLS,
            'notRegistered' => [...self::SEND_TOOLS, 'nimbus_save_request'],
        ];
    }

    public function test_it_registers_the_prompts(): void
    {
        // Act

        $prompts = $this->sendMcpRequest(method: 'prompts/list');

        // Assert

        $this->assertEqualsCanonicalizing(
            expected: ['smoke_test_route', 'check_validation'],
            actual: $prompts->names('prompts'),
        );
    }

    public function test_it_registers_the_saved_request_resource(): void
    {
        // Act

        $templates = $this->sendMcpRequest(method: 'resources/templates/list');

        // Assert

        $this->assertSame(
            expected: ['saved_request'],
            actual: $templates->names('resourceTemplates'),
        );
    }

    public function test_it_marks_the_read_tools_as_read_only(): void
    {
        // Act

        $tools = $this->listTools()->response['result']['tools'];

        // Assert

        $readOnlyHints = collect($tools)->mapWithKeys(
            fn (array $tool): array => [$tool['name'] => $tool['annotations']['readOnlyHint'] ?? false],
        );

        $this->assertSame(
            expected: [
                'nimbus_list_routes' => true,
                'nimbus_describe_route' => true,
                'nimbus_build_payload' => true,
                'nimbus_validate_payload' => true,
                'nimbus_decrypt_value' => true,
                'nimbus_list_applications' => true,
                'nimbus_list_environments' => true,
                'nimbus_list_saved_requests' => true,
                'nimbus_send_request' => false,
                'nimbus_explain_response' => true,
                'nimbus_run_request' => false,
            ],
            actual: $readOnlyHints->all(),
        );
    }

    public function test_it_serves_the_input_schema_of_a_tool(): void
    {
        // Act

        $tools = $this->listTools()->response['result']['tools'];

        // Assert

        $inputSchema = collect($tools)->firstWhere('name', 'nimbus_build_payload')['inputSchema'];

        $this->assertSame(
            expected: [
                'type' => 'object',
                'properties' => [
                    'route' => [
                        'type' => 'string',
                        'description' => 'A route id from nimbus_list_routes, or a route name.',
                    ],
                    'mode' => [
                        'type' => 'string',
                        'enum' => ['valid', 'minimal', 'invalid'],
                        'description' => '`valid` fills every field, `minimal` fills required fields only, `invalid` breaks one rule.',
                    ],
                    'overrides' => [
                        'type' => 'object',
                        'description' => 'Values to set. A dotted key such as `user.name` reaches a nested field.',
                    ],
                    'application' => [
                        'type' => 'string',
                        'description' => 'An application key from nimbus_list_applications. Leave it out to search every application. Pass it when a route exists in more than one.',
                    ],
                ],
                'required' => ['route'],
            ],
            actual: $inputSchema,
        );
    }

    public function test_it_rejects_arguments_that_break_the_input_schema(): void
    {
        // Arrange

        $describeRouteActionSpy = $this->spy(DescribeRouteAction::class);

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [],
        );

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('Invalid parameters for tool');

        $describeRouteActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_reports_a_missing_route_as_an_error(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        $routeNotFoundException = RouteNotFoundException::becauseNoRouteMatches(reference: 'GET nowhere');

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andThrow($routeNotFoundException);

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'GET nowhere',
            ],
        );

        // Assert

        $response->assertHasErrors();

        $this->assertSame(
            expected: [
                'error' => [
                    'code' => 'ROUTE_NOT_FOUND',
                    'message' => 'No route matches `GET nowhere`.',
                    'hint' => 'Call nimbus_list_routes to find a route id.',
                ],
            ],
            actual: $response->errorPayload(),
        );
    }

    public function test_it_reports_a_tool_failure_as_an_error(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        $toolException = McpToolException::becauseRouteIsNotFound(
            reference: 'GET nowhere',
            suggestions: [],
        );

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andThrow($toolException);

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'GET nowhere',
            ],
        );

        // Assert

        $response->assertHasErrors();

        $this->assertSame(
            expected: 'ROUTE_NOT_FOUND',
            actual: $response->errorPayload()['error']['code'],
        );
    }

    public function test_it_reports_a_workspace_failure_as_an_error(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andThrow(WorkspaceException::disabled());

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'GET nowhere',
            ],
        );

        // Assert

        $response->assertHasErrors();

        $this->assertSame(
            expected: 'INVALID_INPUT',
            actual: $response->errorPayload()['error']['code'],
        );

        $this->assertSame(
            expected: 'Turn the workspace on in config/nimbus.php, then try again.',
            actual: $response->errorPayload()['error']['hint'],
        );
    }

    public function test_it_reports_a_misconfigured_value_as_an_error(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        $misconfiguredValueException = MisconfiguredValueException::becauseRouteProcessingStrategyIsInvalid('nope');

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andThrow($misconfiguredValueException);

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'GET nowhere',
            ],
        );

        // Assert

        $response->assertHasErrors();

        $this->assertSame(
            expected: 'Fix the Nimbus config, then try again.',
            actual: $response->errorPayload()['error']['hint'],
        );
    }
}
