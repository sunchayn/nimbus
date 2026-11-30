<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Config\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Config\Tools\ListApplicationsTool;
use Sunchayn\Nimbus\Modules\Config\Enums\RoutesProcessingStrategyEnum;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ListApplicationsAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationDescription;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationGlobalHeaders;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListApplicationsTool::class)]
class ListApplicationsIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;

    public function test_it_returns_the_applications(): void
    {
        // Arrange

        $listApplicationsActionMock = $this->mock(ListApplicationsAction::class);

        // Anticipate

        $listApplicationsActionMock
            ->shouldReceive('execute')
            ->andReturn([
                new ApplicationDescription(
                    key: 'main',
                    name: 'Main Application',
                    routesPrefix: 'api',
                    versioned: false,
                    extractionStrategy: RoutesProcessingStrategyEnum::AutoDetect,
                    authGuard: 'web',
                    specialAuthInjector: null,
                    globalHeaders: new ApplicationGlobalHeaders(
                        fixed: ['X-App' => '1.0'],
                        generated: ['X-Request-Id' => '$uuid'],
                    ),
                    isDefault: true,
                ),
            ]);

        // Act

        $response = $this->callTool(name: 'nimbus_list_applications');

        // Assert

        $listApplicationsActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withNoArgs();

        $response->assertOk();

        $this->assertSame(
            expected: [
                'applications' => [
                    [
                        'key' => 'main',
                        'name' => 'Main Application',
                        'routesPrefix' => 'api',
                        'versioned' => false,
                        'extractionStrategy' => 'Laravel Routes',
                        'authGuard' => 'web',
                        'specialAuthInjector' => null,
                        'globalHeaders' => [
                            'fixed' => ['X-App' => '1.0'],
                            'generated' => ['X-Request-Id' => '$uuid'],
                        ],
                        'default' => true,
                    ],
                ],
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_is_available_at_the_read_level(): void
    {
        // Arrange

        config()->set('nimbus.mcp.level', 'read');

        $listApplicationsActionSpy = $this->spy(ListApplicationsAction::class);

        // Act

        $tools = $this->listTools();

        // Assert

        $tools->assertRegistered('nimbus_list_applications');

        $listApplicationsActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_reports_a_failure_as_an_error(): void
    {
        // Arrange

        $listApplicationsActionMock = $this->mock(ListApplicationsAction::class);

        $unknownApplicationException = McpToolException::becauseApplicationIsUnknown(
            application: 'nope',
            known: ['main'],
        );

        // Anticipate

        $listApplicationsActionMock
            ->shouldReceive('execute')
            ->andThrow($unknownApplicationException);

        // Act

        $response = $this->callTool(name: 'nimbus_list_applications');

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('is not configured');
    }

    public function test_it_integrates(): void
    {
        // Act

        $response = $this->callTool(name: 'nimbus_list_applications');

        // Assert

        $response
            ->assertOk()
            ->assertSee('main');
    }
}
