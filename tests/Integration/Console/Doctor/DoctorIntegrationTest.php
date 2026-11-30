<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Console\Doctor;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Console\Doctor\DoctorCommand;
use Sunchayn\Nimbus\Modules\Doctor\Actions\RunDiagnosticsAction;
use Sunchayn\Nimbus\Modules\Doctor\DataTransferObjects\DiagnosticCheckData;
use Sunchayn\Nimbus\Modules\Doctor\Enums\DiagnosticStatusEnum;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(DoctorCommand::class)]
class DoctorIntegrationTest extends TestCase
{
    public function test_it_prints_the_checks_and_succeeds(): void
    {
        // Arrange

        config()->set('app.url', 'http://localhost:8000');
        config()->set('nimbus.base_url', 'http://localhost:8001');

        $runDiagnosticsActionMock = $this->mock(RunDiagnosticsAction::class);

        // Anticipate

        $runDiagnosticsActionMock->shouldReceive('execute')->andReturn([
            new DiagnosticCheckData('Config', DiagnosticStatusEnum::Ok, 'Fine.'),
        ]);

        // Act

        $pendingCommand = $this->artisan('nimbus:doctor');

        // Assert

        $pendingCommand
            ->expectsOutput('[OK] Config: Fine.')
            ->assertSuccessful()
            ->run();

        $runDiagnosticsActionMock
            ->shouldHaveReceived('execute')
            ->withArgs(function (string $pageUrl, string $baseUrl): bool {
                $this->assertSame(
                    expected: 'http://localhost:8000',
                    actual: $pageUrl,
                );

                $this->assertSame(
                    expected: 'http://localhost:8001',
                    actual: $baseUrl,
                );

                return true;
            });
    }

    public function test_it_replaces_hyperlinks_with_their_url(): void
    {
        // Arrange

        $runDiagnosticsActionMock = $this->mock(RunDiagnosticsAction::class);

        // Anticipate

        $runDiagnosticsActionMock
            ->shouldReceive('execute')
            ->andReturn([
                new DiagnosticCheckData(
                    name: 'Server',
                    status: DiagnosticStatusEnum::Warning,
                    message: "Slow.\nSee <a href='https://example.com/guide'>the guide</a>.",
                ),
            ]);

        // Act & Assert

        $this->artisan('nimbus:doctor')
            ->expectsOutput("[WARNING] Server: Slow.\nSee https://example.com/guide.")
            ->assertSuccessful();
    }

    public function test_it_fails_when_a_check_fails(): void
    {
        // Arrange

        $runDiagnosticsActionMock = $this->mock(RunDiagnosticsAction::class);

        // Anticipate

        $runDiagnosticsActionMock
            ->shouldReceive('execute')
            ->andReturn([new DiagnosticCheckData('App key', DiagnosticStatusEnum::Failed, 'Empty.')]);

        // Act & Assert

        $this->artisan('nimbus:doctor')->assertFailed();
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Http::fake(['*' => Http::response('ok')]);

        // Act & Assert

        $this->artisan('nimbus:doctor')
            ->expectsOutputToContain('Config:')
            ->assertSuccessful();
    }
}
