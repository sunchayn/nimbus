<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Routes\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Sunchayn\Nimbus\Mcp\Routes\Tools\ListRoutesTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ListRoutesAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationRoute;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\RouteListResult;
use Sunchayn\Nimbus\Modules\Routes\DataTransferObjects\ExtractedRoute;
use Sunchayn\Nimbus\Modules\Routes\ValueObjects\Endpoint;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\StringSchemaProperty;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\RegistersUsersRoutes;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListRoutesTool::class)]
class ListRoutesIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use RegistersUsersRoutes;

    public function test_it_passes_the_filters_to_the_list_routes_action(): void
    {
        // Arrange

        $listRoutesActionMock = $this->mock(ListRoutesAction::class);

        // Anticipate

        $listRoutesActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new RouteListResult(
                    applicationRoutes: [],
                    total: 0,
                    truncated: false,
                    isMultiApplication: false,
                ),
            );

        // Act

        $this->callTool(
            name: 'nimbus_list_routes',
            arguments: [
                'search' => 'users.store',
                'method' => 'POST',
                'limit' => 5,
            ],
        );

        // Assert

        $listRoutesActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (?string $search, ?string $method, ?string $prefix, int $limit, ?string $application): bool {
                $this->assertSame(
                    expected: 'users.store',
                    actual: $search,
                );

                $this->assertSame(
                    expected: 'POST',
                    actual: $method,
                );

                $this->assertNull($prefix);

                $this->assertSame(
                    expected: 5,
                    actual: $limit,
                );

                $this->assertNull($application);

                return true;
            });
    }

    public function test_it_returns_the_listed_routes_as_structured_content(): void
    {
        // Arrange

        $listRoutesActionMock = $this->mock(ListRoutesAction::class);

        // Anticipate

        $listRoutesActionMock
            ->shouldReceive('execute')
            ->andReturn($this->routeListResult(isMultiApplication: false));

        // Act

        $response = $this->callTool(name: 'nimbus_list_routes');

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: [
                'routes' => [
                    [
                        'id' => 'POST api/users',
                        'method' => 'POST',
                        'uri' => '/api/users',
                        'name' => 'users.store',
                        'required' => ['email'],
                        'hasExtractionError' => false,
                    ],
                ],
                'total' => 1,
                'truncated' => false,
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_names_the_application_of_each_route_when_several_are_configured(): void
    {
        // Arrange

        $listRoutesActionMock = $this->mock(ListRoutesAction::class);

        // Anticipate

        $listRoutesActionMock
            ->shouldReceive('execute')
            ->andReturn($this->routeListResult(isMultiApplication: true));

        // Act

        $response = $this->callTool(name: 'nimbus_list_routes');

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: [
                'application' => 'main',
                'id' => 'POST api/users',
                'method' => 'POST',
                'uri' => '/api/users',
                'name' => 'users.store',
                'required' => ['email'],
                'hasExtractionError' => false,
            ],
            actual: $response->structuredContent()['routes'][0],
        );
    }

    public function test_it_flags_a_route_with_an_extraction_error_and_a_truncated_list(): void
    {
        // Arrange

        $listRoutesActionMock = $this->mock(ListRoutesAction::class);

        $rulesExtractionError = new RulesExtractionError(new RuntimeException('Rules could not be read'));

        $routeListResult = $this->routeListResult(
            isMultiApplication: false,
            schema: new Schema([], $rulesExtractionError),
            total: 2,
        );

        // Anticipate

        $listRoutesActionMock
            ->shouldReceive('execute')
            ->andReturn($routeListResult);

        // Act

        $response = $this->callTool(name: 'nimbus_list_routes');

        // Assert

        $response->assertOk();

        $this->assertTrue($response->structuredContent()['routes'][0]['hasExtractionError']);

        $this->assertSame(
            expected: 2,
            actual: $response->structuredContent()['total'],
        );

        $this->assertTrue($response->structuredContent()['truncated']);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->registerUsersRoutes();

        // Act

        $response = $this->callTool(
            name: 'nimbus_list_routes',
            arguments: [
                'method' => 'POST',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('POST api/users')
            ->assertDontSee('GET api/users');
    }

    /*
     * Generators.
     */

    private function routeListResult(
        bool $isMultiApplication,
        ?Schema $schema = null,
        int $total = 1,
    ): RouteListResult {
        $extractedRoute = new ExtractedRoute(
            new Endpoint('v1', 'users', '/api/users'),
            ['POST'],
            $schema ?? new Schema([new StringSchemaProperty(name: 'email', required: true)]),
            ['name' => 'users.store'],
        );

        return new RouteListResult(
            applicationRoutes: [new ApplicationRoute('main', $extractedRoute)],
            total: $total,
            truncated: $total > 1,
            isMultiApplication: $isMultiApplication,
        );
    }
}
