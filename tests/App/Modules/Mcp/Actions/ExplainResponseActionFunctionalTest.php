<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Mcp\Actions;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ExplainResponseAction;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Mcp\Services\SentRequestStore;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryBasePath;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ExplainResponseAction::class)]
class ExplainResponseActionFunctionalTest extends TestCase
{
    use UsesTemporaryBasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryBasePath();
    }

    public function test_it_explains_an_exception_first(): void
    {
        // Arrange

        $exception = [
            'class' => 'LogicException',
            'message' => 'Boom',
            'file' => 'a.php',
            'line' => 9,
            'trace' => ['b.php:3 call()'],
        ];

        $id = $this->storeSentRequest(
            status: 500,
            body: 'x',
            insight: $this->insight(['exception' => $exception]),
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertSame(
            expected: $id,
            actual: $result->sentRequestId,
        );

        $this->assertSame(
            expected: 'POST api/users',
            actual: $result->route,
        );

        $this->assertSame(
            expected: 500,
            actual: $result->status,
        );

        $this->assertStringContainsString(
            needle: 'LogicException',
            haystack: $result->explanation->cause,
        );

        $this->assertContains(
            needle: 'Thrown at a.php:9.',
            haystack: $result->explanation->evidence,
        );
    }

    public function test_it_names_the_fields_of_a_validation_error(): void
    {
        // Arrange

        $id = $this->storeSentRequest(
            status: 422,
            body: ['errors' => ['email' => ['The email field is required.']]],
            insight: $this->insight(),
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertSame(
            expected: 'Validation failed on `email`.',
            actual: $result->explanation->cause,
        );

        $this->assertContains(
            needle: '`email`: The email field is required.',
            haystack: $result->explanation->evidence,
        );
    }

    public function test_it_reports_the_denied_authorization_check(): void
    {
        // Arrange

        $authCheck = ['ability' => 'update', 'result' => false, 'arguments' => [], 'user' => '5'];

        $id = $this->storeSentRequest(
            status: 403,
            body: [],
            insight: $this->insight(['authChecks' => [$authCheck]]),
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertContains(
            needle: 'Denied `update` for user 5.',
            haystack: $result->explanation->evidence,
        );
    }

    public function test_it_works_without_an_insight_and_for_a_success(): void
    {
        // Arrange

        $id = $this->storeSentRequest(
            status: 200,
            body: [],
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertSame(
            expected: 'The request was handled without an error.',
            actual: $result->explanation->cause,
        );

        $this->assertStringContainsString(
            needle: 'No insight',
            haystack: $result->explanation->evidence[0],
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('statusProvider')]
    public function test_it_explains_a_status(int $status, mixed $body, string $expectedCause): void
    {
        // Arrange

        $id = $this->storeSentRequest(
            status: $status,
            body: $body,
            insight: $this->insight(),
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertStringContainsString(
            needle: $expectedCause,
            haystack: $result->explanation->cause,
        );
    }

    public static function statusProvider(): Generator
    {
        yield 'unauthenticated' => [
            'status' => 401,
            'body' => [],
            'expectedCause' => 'not authenticated',
        ];

        yield 'forbidden without a recorded check' => [
            'status' => 403,
            'body' => [],
            'expectedCause' => 'not recorded',
        ];

        yield 'not found without a message' => [
            'status' => 404,
            'body' => [],
            'expectedCause' => 'No route matched, or a bound model was not found.',
        ];

        yield 'not found with a message' => [
            'status' => 404,
            'body' => ['message' => 'No query results'],
            'expectedCause' => 'Message: No query results',
        ];

        yield 'method not allowed' => [
            'status' => 405,
            'body' => [],
            'expectedCause' => 'does not accept this method',
        ];

        yield 'csrf mismatch' => [
            'status' => 419,
            'body' => [],
            'expectedCause' => 'CSRF',
        ];

        yield 'validation without errors' => [
            'status' => 422,
            'body' => [],
            'expectedCause' => 'Validation failed.',
        ];

        yield 'throttled' => [
            'status' => 429,
            'body' => [],
            'expectedCause' => 'throttled',
        ];

        yield 'server error without an exception' => [
            'status' => 500,
            'body' => [],
            'expectedCause' => 'no exception was recorded',
        ];
    }

    public function test_it_lists_the_logs_and_the_slowest_query(): void
    {
        // Arrange

        $id = $this->storeSentRequest(
            status: 200,
            body: [],
            insight: $this->insight([
                'queryCount' => 2,
                'queries' => [
                    ['sql' => 'select 1', 'timeMs' => 1.5],
                    ['sql' => 'select 2', 'timeMs' => 9.5],
                ],
                'logs' => [
                    ['level' => 'warning', 'message' => 'Careful'],
                ],
            ]),
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertContains(
            needle: 'Log warning: Careful',
            haystack: $result->explanation->evidence,
        );

        $this->assertContains(
            needle: '2 queries ran.',
            haystack: $result->explanation->evidence,
        );

        $this->assertContains(
            needle: 'Slowest query, 9.5 ms: select 2',
            haystack: $result->explanation->evidence,
        );
    }

    public function test_it_reports_a_guest_in_a_denied_check(): void
    {
        // Arrange

        $authCheck = ['ability' => 'view', 'result' => false, 'arguments' => [], 'user' => null];

        $id = $this->storeSentRequest(
            status: 403,
            body: [],
            insight: $this->insight(['authChecks' => [$authCheck]]),
        );

        $action = resolve(ExplainResponseAction::class);

        // Act

        $result = $action->execute($id);

        // Assert

        $this->assertContains(
            needle: 'Denied `view` for a guest.',
            haystack: $result->explanation->evidence,
        );
    }

    public function test_it_fails_for_an_unknown_sent_request_id(): void
    {
        // Arrange

        $action = resolve(ExplainResponseAction::class);

        // Assert

        $this->expectException(McpToolException::class);

        // Act

        $action->execute('nope');
    }

    /*
     * Generators.
     */

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function insight(array $overrides = []): array
    {
        return $overrides + [
            'exception' => null,
            'authChecks' => [],
            'queryCount' => 0,
            'queries' => [],
            'logs' => [],
        ];
    }

    /*
     * Seeders.
     */

    /**
     * @param  array<string, mixed>|null  $insight
     */
    private function storeSentRequest(int $status, mixed $body, ?array $insight = null): string
    {
        return resolve(SentRequestStore::class)->put([
            'route' => 'POST api/users',
            'response' => ['status' => $status, 'headers' => [], 'body' => $body],
            'insight' => $insight,
        ]);
    }
}
