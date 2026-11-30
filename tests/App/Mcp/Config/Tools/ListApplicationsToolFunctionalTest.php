<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Mcp\Config\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Config\Tools\ListApplicationsTool;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListApplicationsTool::class)]
class ListApplicationsToolFunctionalTest extends TestCase
{
    public function test_it_defines_a_read_only_tool_without_arguments(): void
    {
        // Arrange

        $tool = resolve(ListApplicationsTool::class);

        // Act

        $definition = $tool->definition();

        // Assert

        $this->assertSame(
            'nimbus_list_applications',
            $definition->name,
        );

        $this->assertArrayNotHasKey(
            'required',
            $definition->inputSchema,
        );

        $this->assertTrue($definition->annotations->readOnlyHint);
    }
}
