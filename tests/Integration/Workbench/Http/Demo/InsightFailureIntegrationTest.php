<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Magic\Services\Insights\InsightStore;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\InsightController;

#[CoversClass(InsightController::class)]
class InsightFailureIntegrationTest extends TestCase
{
    private const ID = 'aaaaaaaa-1111-2222-3333-bbbbbbbbbbbb';

    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    protected function tearDown(): void
    {
        resolve(InsightStore::class)->pull(self::ID);

        parent::tearDown();
    }

    public function test_it_captures_the_exception_with_code_frames(): void
    {
        // Act

        $response = $this->getJson(route('demo.insight.failure'), [InsightStore::HEADER => self::ID]);

        $insight = resolve(InsightStore::class)->pull(self::ID);

        // Assert

        $response->assertStatus(500);

        $this->assertSame(
            expected: \RuntimeException::class,
            actual: $insight['exception']['class'],
        );

        $this->assertSame(
            expected: 'Insight demo failure.',
            actual: $insight['exception']['message'],
        );

        $this->assertNotEmpty($insight['exception']['trace'][0]['code']);
    }
}
