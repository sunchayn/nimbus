<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\ValueObjects;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Relay\ValueObjects\StatusCode;

#[CoversClass(StatusCode::class)]
class StatusCodeUnitTest extends TestCase
{
    #[DataProvider('statusCodeProvider')]
    public function test_it_returns_the_status_text(int $value, string $expectedText): void
    {
        // Arrange

        $statusCode = new StatusCode($value);

        // Act

        $text = $statusCode->toText();

        // Assert

        $this->assertSame(
            expected: $expectedText,
            actual: $text,
        );
    }

    public static function statusCodeProvider(): Generator
    {
        yield 'standard code' => [
            'value' => 200,
            'expectedText' => 'OK',
        ];

        yield 'expired page' => [
            'value' => 419,
            'expectedText' => 'Page Expired',
        ];

        yield 'dump and die' => [
            'value' => 999,
            'expectedText' => 'dd()',
        ];

        yield 'unknown code' => [
            'value' => 599,
            'expectedText' => 'Non-standard Status Code.',
        ];
    }
}
