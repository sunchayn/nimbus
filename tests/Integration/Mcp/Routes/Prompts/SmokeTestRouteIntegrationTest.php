<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Routes\Prompts;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Routes\Prompts\SmokeTestRoutePrompt;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SmokeTestRoutePrompt::class)]
class SmokeTestRouteIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;

    public function test_it_serves_the_prompt(): void
    {
        // Act

        $response = $this->getPrompt(
            name: 'smoke_test_route',
            arguments: [
                'route' => 'POST api/users',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('POST api/users')
            ->assertSee('nimbus_send_request');
    }
}
