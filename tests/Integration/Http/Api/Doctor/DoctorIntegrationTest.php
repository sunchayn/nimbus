<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Doctor;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Http\Api\Doctor\Controllers\DoctorController;
use Sunchayn\Nimbus\Modules\Doctor\Actions\RunDiagnosticsAction;
use Sunchayn\Nimbus\Modules\Doctor\DataTransferObjects\DiagnosticCheckData;
use Sunchayn\Nimbus\Modules\Doctor\Enums\DiagnosticStatusEnum;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(DoctorController::class)]
class DoctorIntegrationTest extends TestCase
{
    public function test_it_returns_the_checks(): void
    {
        // Arrange

        config()->set('nimbus.base_url', 'http://localhost:8001');

        $runDiagnosticsActionMock = $this->mock(RunDiagnosticsAction::class);

        // Anticipate

        $runDiagnosticsActionMock
            ->shouldReceive('execute')
            ->andReturn([new DiagnosticCheckData('Config', DiagnosticStatusEnum::Ok, 'Fine.')]);

        // Act

        $response = $this->getJson(route('nimbus.api.doctor'));

        // Assert

        $runDiagnosticsActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $pageUrl, string $baseUrl): bool {
                $this->assertSame(
                    expected: url(''),
                    actual: $pageUrl,
                );

                $this->assertSame(
                    expected: 'http://localhost:8001',
                    actual: $baseUrl,
                );

                return true;
            });

        $response
            ->assertOk()
            ->assertExactJson([
                ['name' => 'Config', 'status' => 'ok', 'message' => 'Fine.'],
            ]);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Http::fake(['*' => Http::response('ok')]);

        // Act

        $response = $this->getJson(route('nimbus.api.doctor'));

        // Assert

        $response
            ->assertOk()
            ->assertJsonFragment(['name' => 'Config']);
    }
}
