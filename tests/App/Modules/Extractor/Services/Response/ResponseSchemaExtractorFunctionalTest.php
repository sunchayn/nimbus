<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Extractor\Services\Response;

use Illuminate\Routing\Route;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Extractor\Actions\InferSchemaFromArrayAction;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\DataTransferObjects\ExtractableResponseData;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\ResponseSchemaExtractor;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\Strategies\JsonResourceStrategy;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\Strategies\PaginatedResourceCollectionStrategy;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\Strategies\RawJsonResponseStrategy;
use Sunchayn\Nimbus\Modules\Extractor\Services\Response\Strategies\SpatieDataObjectResponseStrategy;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\StringSchemaProperty;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ResponseSchemaExtractor::class)]
class ResponseSchemaExtractorFunctionalTest extends TestCase
{
    private PaginatedResourceCollectionStrategy|MockInterface $paginatedResourceCollectionStrategyMock;

    private JsonResourceStrategy|MockInterface $jsonResourceStrategyMock;

    private SpatieDataObjectResponseStrategy|MockInterface $spatieDataObjectResponseStrategyMock;

    private RawJsonResponseStrategy|MockInterface $rawJsonResponseStrategyMock;

    private InferSchemaFromArrayAction|MockInterface $inferSchemaFromArrayActionMock;

    private ResponseSchemaExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paginatedResourceCollectionStrategyMock = $this->mock(PaginatedResourceCollectionStrategy::class);
        $this->jsonResourceStrategyMock = $this->mock(JsonResourceStrategy::class);
        $this->spatieDataObjectResponseStrategyMock = $this->mock(SpatieDataObjectResponseStrategy::class);
        $this->rawJsonResponseStrategyMock = $this->mock(RawJsonResponseStrategy::class);
        $this->inferSchemaFromArrayActionMock = $this->mock(InferSchemaFromArrayAction::class);

        $this->extractor = resolve(ResponseSchemaExtractor::class);
    }

    public function test_it_delegates_to_strategies(): void
    {
        // Arrange

        $schema = new Schema([new StringSchemaProperty('dummy')]);

        $routeMock = $this->mock(Route::class);

        $data = new ExtractableResponseData($routeMock, null);

        // Anticipate

        $routeMock
            ->shouldReceive('getControllerClass')
            ->andReturn(null);

        $this
            ->paginatedResourceCollectionStrategyMock
            ->shouldReceive('attempt')
            ->andReturn(null);

        $this
            ->jsonResourceStrategyMock
            ->shouldReceive('attempt')
            ->andReturn(null);

        $this
            ->spatieDataObjectResponseStrategyMock
            ->shouldReceive('attempt')
            ->andReturn($schema);

        // Act

        $actual = $this->extractor->extract($data);

        // Assert

        $this
            ->paginatedResourceCollectionStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($data->route);

        $this
            ->jsonResourceStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($data->route);

        $this
            ->spatieDataObjectResponseStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($data->route);

        $this->assertSame(
            expected: $schema,
            actual: $actual,
        );
    }

    public function test_it_falls_back_to_concrete_payload_transformer_when_route_is_null(): void
    {
        // Arrange

        $data = new ExtractableResponseData(null, ['name' => 'Alice']);

        $fallbackSchema = new Schema([new StringSchemaProperty('name')]);

        // Anticipate

        $this->inferSchemaFromArrayActionMock
            ->shouldReceive('execute')
            ->andReturn($fallbackSchema);

        // Act

        $actual = $this->extractor->extract($data);

        // Assert

        $this->inferSchemaFromArrayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->with(['name' => 'Alice']);

        $this->assertSame(
            expected: $fallbackSchema,
            actual: $actual,
        );
    }

    public function test_it_falls_back_to_concrete_payload_transformer_when_strategies_yield_null(): void
    {
        // Arrange

        $routeMock = $this->mock(Route::class);
        $data = new ExtractableResponseData($routeMock, ['name' => 'Alice']);

        $fallbackSchema = new Schema([new StringSchemaProperty('name')]);

        // Anticipate

        $this->paginatedResourceCollectionStrategyMock
            ->shouldReceive('attempt')
            ->andReturn(null);

        $this->jsonResourceStrategyMock
            ->shouldReceive('attempt')
            ->andReturn(null);

        $this->spatieDataObjectResponseStrategyMock
            ->shouldReceive('attempt')
            ->andReturn(null);

        $this->rawJsonResponseStrategyMock
            ->shouldReceive('attempt')
            ->andReturn(null);

        $this->inferSchemaFromArrayActionMock
            ->shouldReceive('execute')
            ->andReturn($fallbackSchema);

        // Act

        $actual = $this->extractor->extract($data);

        // Assert

        $this->paginatedResourceCollectionStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($routeMock);

        $this->jsonResourceStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($routeMock);

        $this->spatieDataObjectResponseStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($routeMock);

        $this->rawJsonResponseStrategyMock
            ->shouldHaveReceived('attempt')
            ->once()
            ->with($routeMock);

        $this->inferSchemaFromArrayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->with(['name' => 'Alice']);

        $this->assertSame(
            expected: $fallbackSchema,
            actual: $actual,
        );
    }
}
