<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Console\Mcp;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Console\Mcp\NimbusMcpRequestCommand;
use Sunchayn\Nimbus\Modules\Mcp\Actions\HandleKernelRequestAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ExecutionRequestData;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ExecutionResultData;
use Sunchayn\Nimbus\Modules\Mcp\Services\Executors\ProcessRequestExecutor;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusMcpRequestCommand::class)]
class NimbusMcpRequestIntegrationTest extends TestCase
{
    public function test_it_handles_the_request_from_the_input_and_prints_the_marked_result(): void
    {
        // Arrange

        $handleKernelRequestActionMock = $this->mock(HandleKernelRequestAction::class);

        $this->registerCommandWithInput(json_encode([
            'method' => 'POST',
            'path' => '/api/users',
            'transactionMode' => true,
        ]));

        // Anticipate

        $handleKernelRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(new ExecutionResultData(
                status: 201,
                headers: ['x-a' => 'b'],
                body: '{"id":1}',
                durationMs: 1.5,
            ));

        // Act

        $exitCode = Artisan::call(NimbusMcpRequestCommand::class);

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        $this->assertStringContainsString(
            needle: ProcessRequestExecutor::MARKER.'{"status":201',
            haystack: Artisan::output(),
        );

        $handleKernelRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (ExecutionRequestData $executionRequestData): bool {
                $this->assertSame(
                    expected: 'POST',
                    actual: $executionRequestData->method,
                );

                $this->assertSame(
                    expected: '/api/users',
                    actual: $executionRequestData->path,
                );

                $this->assertTrue($executionRequestData->transactionMode);

                return true;
            });
    }

    public function test_it_fails_when_the_input_is_not_valid_json(): void
    {
        // Arrange

        $handleKernelRequestActionSpy = $this->spy(HandleKernelRequestAction::class);

        $this->registerCommandWithInput('not json');

        // Act

        $exitCode = Artisan::call(NimbusMcpRequestCommand::class);

        // Assert

        $this->assertSame(
            expected: 1,
            actual: $exitCode,
        );

        $handleKernelRequestActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Route::get('/api/ping', fn (): array => ['pong' => true]);

        $this->registerCommandWithInput(json_encode([
            'method' => 'GET',
            'path' => '/api/ping',
        ]));

        // Act

        $exitCode = Artisan::call(NimbusMcpRequestCommand::class);

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        $this->assertStringContainsString(
            needle: ProcessRequestExecutor::MARKER.'{"status":200',
            haystack: Artisan::output(),
        );
    }

    /*
     * Helpers.
     */

    private function registerCommandWithInput(string $input): void
    {
        $command = new class($input) extends NimbusMcpRequestCommand
        {
            public function __construct(private readonly string $rawInput)
            {
                parent::__construct();
            }

            protected function readInput(): string
            {
                return $this->rawInput;
            }
        };

        Artisan::registerCommand($command);
    }
}
