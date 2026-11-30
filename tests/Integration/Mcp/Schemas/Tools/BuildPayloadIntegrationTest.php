<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Schemas\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Schemas\Tools\BuildPayloadTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\BuildPayloadAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\PayloadBuildResult;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\RegistersUsersRoutes;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(BuildPayloadTool::class)]
class BuildPayloadIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use RegistersUsersRoutes;

    public function test_it_passes_the_payload_options_to_the_build_payload_action(): void
    {
        // Arrange

        $buildPayloadActionMock = $this->mock(BuildPayloadAction::class);

        // Anticipate

        $buildPayloadActionMock
            ->shouldReceive('execute')
            ->andReturn($this->payloadBuildResult());

        // Act

        $this->callTool(
            name: 'nimbus_build_payload',
            arguments: [
                'route' => 'POST api/users',
                'mode' => 'minimal',
                'overrides' => [
                    'name' => 'Ada',
                ],
            ],
        );

        // Assert

        $buildPayloadActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $route, string $mode, array $overrides, ?string $application): bool {
                $this->assertSame(
                    expected: 'POST api/users',
                    actual: $route,
                );

                $this->assertSame(
                    expected: 'minimal',
                    actual: $mode,
                );

                $this->assertSame(
                    expected: ['name' => 'Ada'],
                    actual: $overrides,
                );

                return true;
            });
    }

    public function test_it_returns_the_built_payload(): void
    {
        // Arrange

        $buildPayloadActionMock = $this->mock(BuildPayloadAction::class);

        // Anticipate

        $buildPayloadActionMock
            ->shouldReceive('execute')
            ->andReturn($this->payloadBuildResult());

        // Act

        $response = $this->callTool(
            name: 'nimbus_build_payload',
            arguments: [
                'route' => 'POST api/users',
            ],
        );

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: [
                'route' => 'POST api/users',
                'mode' => 'minimal',
                'payload' => ['name' => 'Ada'],
                'notes' => ['A note.'],
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->registerUsersRoutes();

        // Act

        $response = $this->callTool(
            name: 'nimbus_build_payload',
            arguments: [
                'route' => 'POST api/users',
                'mode' => 'minimal',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('user@example.com');
    }

    /*
     * Generators.
     */

    private function payloadBuildResult(): PayloadBuildResult
    {
        return new PayloadBuildResult(
            route: 'POST api/users',
            mode: 'minimal',
            payload: ['name' => 'Ada'],
            notes: ['A note.'],
        );
    }
}
