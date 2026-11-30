<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Magic\Listeners;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Sunchayn\Nimbus\Modules\Magic\Listeners\SandboxModeListener;
use Sunchayn\Nimbus\Modules\Magic\Services\Insights\InsightStore;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SandboxModeListener::class)]
class SandboxModeListenerFunctionalTest extends TestCase
{
    private const ID = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The demo route queues a job on the database connection and calls another server.
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Http::fake(['*' => Http::response(['now' => 'later'])]);
    }

    protected function tearDown(): void
    {
        resolve(InsightStore::class)->pull(self::ID);

        parent::tearDown();
    }

    public function test_it_captures_mail_notifications_and_jobs_in_sandbox_mode(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.sandbox'), [
            InsightStore::HEADER => self::ID,
            NimbusHeaderEnum::Sandbox->value => 'mail, notifications, queue',
        ]);

        $insight = resolve(InsightStore::class)->pull(self::ID);

        // Assert

        $response->assertOk();

        $this->assertIsArray($insight);

        $this->assertSame(
            expected: [],
            actual: $insight['mail'],
        );

        $this->assertSame(
            expected: 'Sandbox demo',
            actual: $insight['sandbox']['mail'][0]['subject'],
        );

        $this->assertSame(
            expected: ['demo@example.com'],
            actual: $insight['sandbox']['mail'][0]['to'],
        );

        $this->assertStringContainsString(
            needle: 'Hello from the sandbox demo.',
            haystack: $insight['sandbox']['mail'][0]['body'],
        );

        $this->assertSame(
            expected: ['mail'],
            actual: $insight['sandbox']['notifications'][0]['channels'],
        );

        $this->assertStringEndsWith(
            suffix: '@anonymous',
            string: $insight['sandbox']['notifications'][0]['notification'],
        );

        $this->assertSame(
            expected: 'Illuminate\\Notifications\\AnonymousNotifiable',
            actual: $insight['sandbox']['notifications'][0]['notifiable'],
        );

        $this->assertSame(
            expected: 'default',
            actual: $insight['sandbox']['jobs'][0]['queue'],
        );

        $this->assertSame(
            expected: 'Illuminate\\Queue\\CallQueuedClosure',
            actual: $insight['sandbox']['jobs'][0]['job'],
        );
    }

    public function test_it_lists_a_sandboxed_kind_that_captured_nothing(): void
    {
        // Act

        $response = $this->getJson(route('demo.rate-limit'), [
            InsightStore::HEADER => self::ID,
            NimbusHeaderEnum::Sandbox->value => 'mail, queue',
        ]);

        $insight = resolve(InsightStore::class)->pull(self::ID);

        // Assert

        $response->assertOk();

        $this->assertIsArray($insight);

        $this->assertSame(
            expected: ['mail' => [], 'jobs' => []],
            actual: $insight['sandbox'],
        );
    }

    public function test_it_captures_nothing_without_the_sandbox_header(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.activity'), [InsightStore::HEADER => self::ID]);

        $insight = resolve(InsightStore::class)->pull(self::ID);

        // Assert

        $response->assertOk();

        $this->assertIsArray($insight);

        $this->assertSame(
            expected: [],
            actual: $insight['sandbox'],
        );
    }

    public function test_it_keeps_the_insight_working_when_events_are_faked(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.activity'), [
            InsightStore::HEADER => self::ID,
            NimbusHeaderEnum::Sandbox->value => 'events',
        ]);

        // Assert

        $response->assertOk();

        $this->assertIsArray(resolve(InsightStore::class)->pull(self::ID));
    }
}
