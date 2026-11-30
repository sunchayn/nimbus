<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Extractor\Services\Response\Strategies;

use Generator;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Modules\Extractor\Actions\InferSchemaFromResourceAstAction;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\Strategies\PaginatedResourceCollectionStrategy;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\StringSchemaProperty;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\ResponseDemoController;
use Workbench\App\Http\Resources\DemoPostResource;

#[CoversClass(PaginatedResourceCollectionStrategy::class)]
class PaginatedResourceCollectionStrategyFunctionalTest extends TestCase
{
    /**
     * @param  list<string>  $metaKeys
     */
    #[DataProvider('paginatorProvider')]
    public function test_it_wraps_a_paginated_collection_in_the_data_links_and_meta_envelope(
        string $controllerMethod,
        array $metaKeys,
    ): void {
        // Arrange

        $inferSchemaFromResourceAstActionMock = $this->mock(InferSchemaFromResourceAstAction::class);

        $strategy = resolve(PaginatedResourceCollectionStrategy::class);

        // Anticipate

        $inferSchemaFromResourceAstActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new Schema([new StringSchemaProperty('title')]),
            );

        // Act

        $schema = $strategy->attempt(
            $this->makeRoute($controllerMethod),
        );

        // Assert

        $inferSchemaFromResourceAstActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $resourceClass): bool {
                $this->assertSame(
                    expected: DemoPostResource::class,
                    actual: $resourceClass,
                );

                return true;
            });

        $shape = $schema->toJsonSchema();

        $this->assertSame(
            expected: ['data', 'links', 'meta'],
            actual: array_keys($shape['properties']),
        );

        $this->assertSame(
            expected: 'array',
            actual: $shape['properties']['data']['type'],
        );

        $this->assertArrayHasKey(
            key: 'title',
            array: $shape['properties']['data']['items']['properties'],
        );

        $this->assertSame(
            expected: $metaKeys,
            actual: array_keys($shape['properties']['meta']['properties']),
        );

        $this->assertSame(
            expected: ['first', 'last', 'prev', 'next'],
            actual: array_keys($shape['properties']['links']['properties']),
        );
    }

    public static function paginatorProvider(): Generator
    {
        yield 'length aware paginator' => [
            'controllerMethod' => 'paginated',
            'metaKeys' => ['current_page', 'from', 'last_page', 'links', 'path', 'per_page', 'to', 'total'],
        ];

        yield 'simple paginator' => [
            'controllerMethod' => 'simplePaginated',
            'metaKeys' => ['current_page', 'from', 'path', 'per_page', 'to'],
        ];

        yield 'cursor paginator through a variable' => [
            'controllerMethod' => 'cursorPaginated',
            'metaKeys' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ];
    }

    public function test_it_skips_a_resource_that_is_not_paginated(): void
    {
        // Arrange

        $inferSchemaFromResourceAstActionSpy = $this->spy(InferSchemaFromResourceAstAction::class);

        $strategy = resolve(PaginatedResourceCollectionStrategy::class);

        // Act

        $schema = $strategy->attempt(
            $this->makeRoute('jsonResource'),
        );

        // Assert

        $this->assertNull($schema);

        $inferSchemaFromResourceAstActionSpy->shouldNotHaveReceived('execute');
    }

    /*
     * Generators.
     */

    private function makeRoute(string $controllerMethod): Route
    {
        return new Route(
            methods: ['GET'],
            uri: 'responses',
            action: [
                'uses' => ResponseDemoController::class."@{$controllerMethod}",
                'controller' => ResponseDemoController::class."@{$controllerMethod}",
            ],
        );
    }
}
