<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Console\Mcp;

use Mcp\Server\Transport\StdioTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Console\Mcp\NimbusMcpCommand;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryBasePath;
use Sunchayn\Nimbus\Tests\Support\Stubs\McpStdioTransport;
use Sunchayn\Nimbus\Tests\TestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

#[CoversClass(NimbusMcpCommand::class)]
class NimbusMcpIntegrationTest extends TestCase
{
    use UsesTemporaryBasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryBasePath();
    }

    public function test_it_prints_the_client_config(): void
    {
        // Act & Assert

        $this->artisan(
            command: NimbusMcpCommand::class,
            parameters: ['--install' => true],
        )
            ->expectsOutputToContain('nimbus:mcp')
            ->assertSuccessful();
    }

    public function test_it_merges_the_config_into_the_mcp_file(): void
    {
        // Arrange

        $path = base_path('.mcp.json');

        $existingConfig = (string) json_encode(['mcpServers' => ['other' => ['command' => 'x']]]);

        file_put_contents(
            $path,
            $existingConfig,
        );

        // Act

        $exitCode = $this->artisan(
            command: NimbusMcpCommand::class,
            parameters: ['--install' => true, '--write' => true],
        )
            ->run();

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        $written = json_decode((string) file_get_contents($path), true);

        $this->assertArrayHasKey(
            key: 'other',
            array: $written['mcpServers'],
        );

        $this->assertArrayHasKey(
            key: 'nimbus',
            array: $written['mcpServers'],
        );
    }

    public function test_it_creates_the_mcp_file_when_it_is_missing(): void
    {
        // Act

        $exitCode = $this->artisan(
            command: NimbusMcpCommand::class,
            parameters: ['--install' => true, '--write' => true],
        )
            ->run();

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        $written = json_decode((string) file_get_contents(base_path('.mcp.json')), true);

        $this->assertArrayHasKey(
            key: 'nimbus',
            array: $written['mcpServers'],
        );
    }

    public function test_it_refuses_to_merge_into_an_invalid_mcp_file(): void
    {
        // Arrange

        $path = base_path('.mcp.json');

        file_put_contents($path, 'not json');

        // Act

        $exitCode = $this->artisan(
            command: NimbusMcpCommand::class,
            parameters: ['--install' => true, '--write' => true],
        )
            ->run();

        // Assert

        $this->assertSame(
            expected: 1,
            actual: $exitCode,
        );

        $this->assertSame(
            expected: 'not json',
            actual: file_get_contents($path),
        );
    }

    public function test_it_rejects_an_unknown_level(): void
    {
        // Arrange

        config(['nimbus.mcp.level' => 'root']);

        // Act & Assert

        $this->artisan(NimbusMcpCommand::class)
            ->expectsOutputToContain('The `nimbus.mcp.level` config must be `read`, `send`, or `write`.')
            ->assertFailed();
    }

    public function test_it_answers_a_client_on_the_stdio_transport(): void
    {
        // Arrange

        $input = fopen('php://temp', 'w+');
        $output = fopen('php://temp', 'w+');

        fwrite($input, $this->encodeMessage($this->initializeMessage()));

        rewind($input);

        $this->app->bind(
            StdioTransport::class,
            fn (): McpStdioTransport => new McpStdioTransport($input, $output),
        );

        // Act

        $exitCode = $this->artisan(NimbusMcpCommand::class)->run();

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        rewind($output);

        $line = (string) fgets($output);

        $response = json_decode($line, true);

        $this->assertSame(
            expected: 'Nimbus',
            actual: $response['result']['serverInfo']['name'] ?? null,
            message: "The server did not answer the initialize request. It wrote: {$line}",
        );
    }

    public function test_it_keeps_stray_output_off_the_protocol_while_the_server_runs(): void
    {
        // Arrange

        $displayErrorsBefore = ini_get('display_errors');

        $bufferLevelBefore = ob_get_level();

        $recordingTransport = new class(fopen('php://temp', 'w+'), fopen('php://temp', 'w+')) extends McpStdioTransport
        {
            public string|false $displayErrors = false;

            public int $bufferLevel = 0;

            public function close(): void
            {
                $this->displayErrors = ini_get('display_errors');

                $this->bufferLevel = ob_get_level();
            }
        };

        $this->app->bind(
            StdioTransport::class,
            fn (): McpStdioTransport => $recordingTransport,
        );

        // Act

        $exitCode = $this->artisan(NimbusMcpCommand::class)->run();

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        $this->assertSame(
            expected: 'stderr',
            actual: $recordingTransport->displayErrors,
        );

        $this->assertSame(
            expected: $bufferLevelBefore + 1,
            actual: $recordingTransport->bufferLevel,
        );

        $this->assertSame(
            expected: $displayErrorsBefore,
            actual: ini_get('display_errors'),
        );

        $this->assertSame(
            expected: $bufferLevelBefore,
            actual: ob_get_level(),
        );
    }

    public function test_it_answers_a_real_client_over_a_process(): void
    {
        // Arrange

        $input = new InputStream;

        $process = new Process(
            command: [PHP_BINARY, dirname(__DIR__, 4).'/vendor/bin/testbench', 'nimbus:mcp'],
            cwd: dirname(__DIR__, 4),
            input: $input,
            timeout: 30,
        );

        // Act

        $process->start();

        $input->write($this->encodeMessage($this->initializeMessage()));

        $input->write($this->encodeMessage(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));

        $input->write($this->encodeMessage(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']));

        $output = '';

        $process->waitUntil(function (string $type, string $data) use (&$output): bool {
            if ($type === Process::OUT) {
                $output .= $data;
            }

            return substr_count($output, "\n") >= 2;
        });

        $input->close();

        $exitCode = $process->wait();

        // Assert

        $lines = array_values(array_filter(explode("\n", $process->getOutput())));

        $this->assertCount(
            expectedCount: 2,
            haystack: $lines,
            message: "The server wrote unexpected lines.\nOutput: {$process->getOutput()}\nErrors: {$process->getErrorOutput()}",
        );

        $responses = array_map(
            fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            $lines,
        );

        $this->assertSame(
            expected: 'Nimbus',
            actual: $responses[0]['result']['serverInfo']['name'],
        );

        $this->assertContains(
            needle: 'nimbus_list_routes',
            haystack: array_column($responses[1]['result']['tools'], 'name'),
        );

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );
    }

    /*
     * Generators.
     */

    /**
     * @return array<string, mixed>
     */
    private function initializeMessage(): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => (object) [],
                'clientInfo' => ['name' => 'phpunit', 'version' => '1.0.0'],
            ],
        ];
    }

    /*
     * Helpers.
     */

    /**
     * @param  array<string, mixed>  $message
     */
    private function encodeMessage(array $message): string
    {
        return json_encode($message)."\n";
    }
}
