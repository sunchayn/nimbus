<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Magic\Services\Insights\InsightStore;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Events\InventorySynced;
use Workbench\App\Http\Controllers\Demo\InsightController;
use Workbench\App\Jobs\SyncInventoryJob;
use Workbench\App\Mail\OrderReceiptMail;
use Workbench\App\Notifications\OrderReceiptNotification;

#[CoversClass(InsightController::class)]
class InsightActivityIntegrationTest extends TestCase
{
    private const ID = 'aaaaaaaa-1111-2222-3333-bbbbbbbbbbbb';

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

    public function test_it_writes_what_the_request_did_before_the_response_is_returned(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.activity'), [InsightStore::HEADER => self::ID]);

        $insight = resolve(InsightStore::class)->pull(self::ID);

        // Assert

        $response->assertOk();

        $this->assertIsArray($insight);

        $this->assertGreaterThanOrEqual(
            7,
            count($insight['queries']),
        );

        $this->assertSame(
            expected: 'select * from sqlite_master where name = ?',
            actual: $insight['queries'][0]['sql'],
        );

        $this->assertSame(
            expected: ['table_1'],
            actual: $insight['queries'][0]['bindings'],
        );

        $this->assertSame(
            expected: 'warning',
            actual: $insight['logs'][0]['level'],
        );

        $this->assertSame(
            expected: 'Insight demo warning.',
            actual: $insight['logs'][0]['message'],
        );

        $this->assertSame(
            expected: ['insight-demo'],
            actual: array_column($insight['gates'], 'ability'),
        );

        $this->assertFalse($insight['gates'][0]['result']);

        $this->assertContains(
            needle: ['operation' => 'miss', 'key' => 'insight-demo-missing'],
            haystack: $insight['cache'],
        );

        $this->assertContains(
            needle: ['operation' => 'write', 'key' => 'insight-demo'],
            haystack: $insight['cache'],
        );

        $this->assertContains(
            needle: ['operation' => 'hit', 'key' => 'insight-demo'],
            haystack: $insight['cache'],
        );

        $this->assertContains(
            needle: ['operation' => 'forget', 'key' => 'insight-demo'],
            haystack: $insight['cache'],
        );

        $this->assertSame(
            expected: [['name' => InventorySynced::class]],
            actual: $insight['events'],
        );

        $this->assertSame(
            expected: SyncInventoryJob::class,
            actual: $insight['jobs'][0]['job'],
        );

        $this->assertSame(
            expected: 'database',
            actual: $insight['jobs'][0]['connection'],
        );

        $this->assertSame(
            expected: 'Your order receipt',
            actual: $insight['mail'][0]['subject'],
        );

        if (version_compare(Application::VERSION, '11.0.0', '>=')) {
            $this->assertSame(
                expected: OrderReceiptMail::class,
                actual: $insight['mail'][0]['mailable'],
            );
        }

        $this->assertSame(
            expected: OrderReceiptNotification::class,
            actual: $insight['notifications'][0]['notification'],
        );

        $this->assertSame(
            expected: 'mail',
            actual: $insight['notifications'][0]['channel'],
        );

        $this->assertSame(
            expected: 'GET',
            actual: $insight['http'][0]['method'],
        );

        $this->assertStringEndsWith(
            suffix: '/demo/time',
            string: $insight['http'][0]['url'],
        );

        $this->assertSame(
            expected: 200,
            actual: $insight['http'][0]['status'],
        );

        $this->assertGreaterThanOrEqual(
            100.0,
            max(array_column($insight['queries'], 'time_ms')),
        );

        $this->assertGreaterThan(
            $insight['queries'][0]['offset_ms'],
            $insight['queries'][1]['offset_ms'],
        );

        $this->assertNull($insight['exception']);

        $this->assertGreaterThan(
            0,
            $insight['peak_memory'],
        );
    }

    public function test_it_does_nothing_without_the_header(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.activity'));

        // Assert

        $response->assertOk();

        $this->assertNull(resolve(InsightStore::class)->pull(self::ID));
    }

    public function test_it_ignores_an_invalid_id(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.activity'), [InsightStore::HEADER => '../bad']);

        // Assert

        $response->assertOk();

        $this->assertNull(resolve(InsightStore::class)->pull('../bad'));
    }
}
