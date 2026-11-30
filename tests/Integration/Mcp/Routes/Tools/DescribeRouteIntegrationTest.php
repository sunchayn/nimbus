<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Routes\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Sunchayn\Nimbus\Mcp\Routes\Tools\DescribeRouteTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\DescribeRouteAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationRoute;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\RouteDescriptionResult;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Routes\DataTransferObjects\ExtractedRoute;
use Sunchayn\Nimbus\Modules\Routes\ValueObjects\Endpoint;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\StringSchemaProperty;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\RegistersUsersRoutes;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(DescribeRouteTool::class)]
class DescribeRouteIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use RegistersUsersRoutes;

    public function test_it_passes_the_route_to_the_describe_route_action(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andReturn($this->routeDescriptionResult(isMultiApplication: false));

        // Act

        $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'users.store',
            ],
        );

        // Assert

        $describeRouteActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->with('users.store', null);
    }

    public function test_it_returns_the_description_of_the_route(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andReturn($this->routeDescriptionResult(isMultiApplication: false));

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'users.store',
            ],
        );

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: [
                'id' => 'POST api/users',
                'method' => 'POST',
                'uri' => '/api/users',
                'name' => 'users.store',
                'required' => ['email'],
                'generatedHeaders' => ['X-Request-Id' => '$uuid'],
                'schema' => [
                    '$schema' => 'https://json-schema.org/draft/2020-12/schema',
                    'type' => 'object',
                    'properties' => [
                        'email' => ['type' => 'string'],
                    ],
                    'required' => ['email'],
                    'additionalProperties' => false,
                ],
                'extractionError' => null,
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_names_the_application_when_several_are_configured(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andReturn($this->routeDescriptionResult(isMultiApplication: true));

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'users.store',
            ],
        );

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: ['application', 'id'],
            actual: array_slice(array_keys($response->structuredContent()), 0, 2),
        );

        $this->assertSame(
            expected: 'main',
            actual: $response->structuredContent()['application'],
        );
    }

    public function test_it_returns_a_rules_extraction_error_as_plain_text(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        $rulesExtractionError = new RulesExtractionError(new RuntimeException('Rules could not be read'));

        $routeDescriptionResult = $this->routeDescriptionResult(
            isMultiApplication: false,
            schema: new Schema([], $rulesExtractionError),
        );

        // Anticipate

        $describeRouteActionMock
            ->shouldReceive('execute')
            ->andReturn($routeDescriptionResult);

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'users.store',
            ],
        );

        // Assert

        $response->assertOk();

        $this->assertStringContainsString(
            needle: 'Rules could not be read',
            haystack: $response->structuredContent()['extractionError'],
        );

        $this->assertStringNotContainsString(
            needle: '<b>',
            haystack: $response->structuredContent()['extractionError'],
        );
    }

    public function test_it_reports_a_missing_route_as_an_error(): void
    {
        // Arrange

        $describeRouteActionMock = $this->mock(DescribeRouteAction::class);

        $routeNotFoundException = McpToolException::becauseRouteIsNotFound(
            reference: 'GET nowhere',
            suggestions: [],
        );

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

    public function test_it_integrates(): void
    {
        // Arrange

        $this->registerUsersRoutes();

        // Act

        $response = $this->callTool(
            name: 'nimbus_describe_route',
            arguments: [
                'route' => 'users.store',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('POST api/users')
            ->assertSee('email');
    }

    /*
     * Generators.
     */

    private function routeDescriptionResult(
        bool $isMultiApplication,
        ?Schema $schema = null,
    ): RouteDescriptionResult {
        $extractedRoute = new ExtractedRoute(
            new Endpoint('v1', 'users', '/api/users'),
            ['POST'],
            $schema ?? new Schema([new StringSchemaProperty(name: 'email', required: true)]),
            ['name' => 'users.store'],
        );

        return new RouteDescriptionResult(
            applicationRoute: new ApplicationRoute('main', $extractedRoute),
            isMultiApplication: $isMultiApplication,
            generatedHeaders: ['X-Request-Id' => '$uuid'],
        );
    }
}
