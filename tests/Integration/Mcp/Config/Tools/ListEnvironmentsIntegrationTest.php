<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Config\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Config\Tools\ListEnvironmentsTool;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\DataTransferObjects\EnvironmentData;
use Sunchayn\Nimbus\Modules\Config\Enums\EnvironmentSourceEnum;
use Sunchayn\Nimbus\Modules\Config\Exceptions\MisconfiguredValueException;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListEnvironmentsTool::class)]
class ListEnvironmentsIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;

    public function test_it_returns_the_environments(): void
    {
        // Arrange

        $activeApplicationResolverMock = $this->mock(ActiveApplicationResolver::class);

        // Anticipate

        $activeApplicationResolverMock
            ->shouldReceive('getEnvironments')
            ->andReturn([
                new EnvironmentData(
                    id: 'current',
                    name: 'Current host',
                    baseUrl: 'http://localhost',
                    enabled: true,
                    source: EnvironmentSourceEnum::Current,
                ),
            ]);

        // Act

        $response = $this->callTool(name: 'nimbus_list_environments');

        // Assert

        $activeApplicationResolverMock
            ->shouldHaveReceived('getEnvironments')
            ->once()
            ->withNoArgs();

        $response->assertOk();

        $this->assertSame(
            expected: [
                'environments' => [
                    [
                        'id' => 'current',
                        'name' => 'Current host',
                        'baseUrl' => 'http://localhost',
                        'enabled' => true,
                        'source' => EnvironmentSourceEnum::Current->value,
                        'detected' => null,
                    ],
                ],
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_reports_a_failure_as_an_error(): void
    {
        // Arrange

        $activeApplicationResolverMock = $this->mock(ActiveApplicationResolver::class);

        $misconfiguredValueException = new MisconfiguredValueException(
            message: 'The environments are unreadable.',
            code: MisconfiguredValueException::INVALID_ENVIRONMENT,
        );

        // Anticipate

        $activeApplicationResolverMock
            ->shouldReceive('getEnvironments')
            ->andThrow($misconfiguredValueException);

        // Act

        $response = $this->callTool(name: 'nimbus_list_environments');

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('INVALID_INPUT');
    }

    public function test_it_integrates(): void
    {
        // Act

        $response = $this->callTool(name: 'nimbus_list_environments');

        // Assert

        $response
            ->assertOk()
            ->assertSee('current');
    }
}
