<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Doctor\Actions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Doctor\Actions\RunDiagnosticsAction;
use Sunchayn\Nimbus\Modules\Doctor\DataTransferObjects\DiagnosticCheckData;
use Sunchayn\Nimbus\Modules\Doctor\Enums\DiagnosticStatusEnum;
use Sunchayn\Nimbus\Modules\Doctor\Services\SingleThreadedServerDetector;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(RunDiagnosticsAction::class)]
#[CoversClass(DiagnosticCheckData::class)]
class RunDiagnosticsActionFunctionalTest extends TestCase
{
    public function test_it_passes_on_a_healthy_setup(): void
    {
        // Arrange

        Http::fake(['*' => Http::response('ok')]);

        $action = resolve(RunDiagnosticsAction::class);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8001',
        );

        // Assert

        $this->assertSame(
            expected: [DiagnosticStatusEnum::Ok],
            actual: array_values(array_unique(array_map(fn (DiagnosticCheckData $check): DiagnosticStatusEnum => $check->status, $checks), SORT_REGULAR)),
        );

        $this->assertCount(
            expectedCount: 6,
            haystack: $checks,
        );

        $this->assertSame(
            expected: ['name' => 'Config', 'status' => 'ok', 'message' => 'The configuration values are valid.'],
            actual: collect($checks)->firstWhere('name', 'Config')?->toArray(),
        );
    }

    public function test_it_reports_a_missing_app_key_and_an_unknown_guard(): void
    {
        // Arrange

        Http::fake(['*' => Http::response('ok')]);

        config()->set('app.key', '');
        config()->set('nimbus.applications.main.auth.guard', 'missing');

        $action = resolve(RunDiagnosticsAction::class);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8001',
        );

        // Assert

        $failed = collect($checks)
            ->filter(fn (DiagnosticCheckData $check): bool => $check->status === DiagnosticStatusEnum::Failed)
            ->map(fn (DiagnosticCheckData $check): string => $check->name)
            ->values()
            ->all();

        $this->assertSame(
            expected: ['App key', 'Guard'],
            actual: $failed,
        );
    }

    public function test_it_reports_an_invalid_config(): void
    {
        // Arrange

        Http::fake(['*' => Http::response('ok')]);

        config()->set('nimbus.environments', ['staging' => ['name' => 'Staging', 'base_url' => 'nope']]);

        $action = resolve(RunDiagnosticsAction::class);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8001',
        );

        // Assert

        $this->assertSame(
            expected: DiagnosticStatusEnum::Failed,
            actual: $checks[0]->status,
        );
    }

    public function test_it_reports_an_unreachable_base_url(): void
    {
        // Arrange

        Http::fake(['*' => fn () => throw new ConnectionException('Connection refused')]);

        $action = resolve(RunDiagnosticsAction::class);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8001',
        );

        // Assert

        $this->assertSame(
            expected: DiagnosticStatusEnum::Failed,
            actual: $checks[5]->status,
        );

        $this->assertStringContainsString(
            needle: 'Connection refused',
            haystack: $checks[5]->message,
        );
    }

    public function test_it_reports_a_single_threaded_server(): void
    {
        // Arrange

        $singleThreadedServerDetectorMock = $this->mock(SingleThreadedServerDetector::class)->makePartial();

        $action = resolve(RunDiagnosticsAction::class);

        // Anticipate

        $singleThreadedServerDetectorMock
            ->shouldReceive('isRunningOnBuiltInServer')
            ->andReturn(true);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8000',
        );

        // Assert

        $this->assertSame(
            expected: DiagnosticStatusEnum::Failed,
            actual: $checks[4]->status,
        );

        $this->assertStringContainsString(
            needle: 'nimbus.base_url',
            haystack: $checks[4]->message,
        );

        $this->assertStringContainsString(
            needle: SingleThreadedServerDetector::GUIDE_URL,
            haystack: $checks[4]->message,
        );

        $this->assertSame(
            expected: DiagnosticStatusEnum::Warning,
            actual: $checks[5]->status,
        );
    }

    public function test_it_checks_the_snapshot_folder_when_enabled(): void
    {
        // Arrange

        Http::fake(['*' => Http::response('ok')]);

        config()->set('nimbus.snapshot', true);

        $action = resolve(RunDiagnosticsAction::class);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8001',
        );

        // Assert

        $this->assertSame(
            expected: DiagnosticStatusEnum::Ok,
            actual: $checks[1]->status,
        );

        $this->assertStringContainsString(
            needle: 'is writable',
            haystack: $checks[1]->message,
        );
    }

    public function test_it_escapes_the_values_in_the_messages(): void
    {
        // Arrange

        Http::fake(['*' => fn () => throw new ConnectionException('<img src=x onerror=alert(1)>')]);

        $action = resolve(RunDiagnosticsAction::class);

        // Act

        $checks = $action->execute(
            pageUrl: 'http://localhost:8000',
            baseUrl: 'http://localhost:8001/<b>',
        );

        // Assert

        $this->assertStringContainsString(
            needle: 'http://localhost:8001/&lt;b&gt; is not reachable. &lt;img src=x onerror=alert(1)&gt;',
            haystack: $checks[5]->message,
        );
    }
}
