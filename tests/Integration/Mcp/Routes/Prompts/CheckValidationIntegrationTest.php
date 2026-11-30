<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Routes\Prompts;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Routes\Prompts\CheckValidationPrompt;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(CheckValidationPrompt::class)]
class CheckValidationIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;

    public function test_it_serves_the_prompt(): void
    {
        // Act

        $response = $this->getPrompt(
            name: 'check_validation',
            arguments: [
                'route' => 'POST api/users',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('POST api/users')
            ->assertSee('nimbus_validate_payload');
    }
}
