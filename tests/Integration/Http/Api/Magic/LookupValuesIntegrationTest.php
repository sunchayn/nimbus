<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Magic;

use Generator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Api\Magic\Controllers\LookupValuesController;
use Sunchayn\Nimbus\Http\Api\Magic\Requests\LookupValuesRequest;
use Sunchayn\Nimbus\Modules\Magic\Actions\ReadLookupValuesAction;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(LookupValuesController::class)]
#[CoversClass(LookupValuesRequest::class)]
class LookupValuesIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_reads_the_pairs_allowed_by_the_exists_rules_of_the_route(): void
    {
        // Arrange

        $readLookupValuesActionMock = $this->mock(ReadLookupValuesAction::class);

        // Anticipate

        $readLookupValuesActionMock
            ->shouldReceive('execute')
            ->andReturn(['users.id' => [2, 1]]);

        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.lookup-values'),
            $this->lookupPayload(),
        );

        // Assert

        $readLookupValuesActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (array $allowed, array $requested): bool {
                $this->assertContains(
                    needle: ['table' => 'users', 'column' => 'id'],
                    haystack: $allowed,
                );

                $this->assertNotContains(
                    needle: ['table' => 'users', 'column' => 'email'],
                    haystack: $allowed,
                );

                $this->assertSame(
                    expected: [['table' => 'users', 'column' => 'id']],
                    actual: $requested,
                );

                return true;
            });

        $response
            ->assertOk()
            ->assertExactJson(['values' => ['users.id' => [2, 1]]]);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function test_it_rejects_an_invalid_payload(array $payload, string $field): void
    {
        // Arrange

        $readLookupValuesActionSpy = $this->spy(ReadLookupValuesAction::class);

        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.lookup-values'),
            $payload,
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $readLookupValuesActionSpy->shouldNotHaveReceived('execute');
    }

    public static function invalidPayloadProvider(): Generator
    {
        $pairs = [['table' => 'users', 'column' => 'id']];

        yield 'missing method' => [
            'payload' => ['endpoint' => 'demo/shapes/rule-coverage', 'pairs' => $pairs],
            'field' => 'method',
        ];

        yield 'missing endpoint' => [
            'payload' => ['method' => 'POST', 'pairs' => $pairs],
            'field' => 'endpoint',
        ];

        yield 'missing pairs' => [
            'payload' => ['method' => 'POST', 'endpoint' => 'demo/shapes/rule-coverage'],
            'field' => 'pairs',
        ];
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });

        DB::table('users')->insert(['id' => 1]);

        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.lookup-values'),
            $this->lookupPayload(),
        );

        // Assert

        $response
            ->assertOk()
            ->assertExactJson(['values' => ['users.id' => [1]]]);
    }

    /*
     * Generators.
     */

    /**
     * @return array<string, mixed>
     */
    private function lookupPayload(): array
    {
        return [
            'method' => 'POST',
            'endpoint' => 'demo/shapes/rule-coverage',
            'pairs' => [['table' => 'users', 'column' => 'id']],
        ];
    }
}
