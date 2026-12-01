<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\DataTransferObjects;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\TransferStats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RedirectHopData;

#[CoversClass(RedirectHopData::class)]
class RedirectHopDataUnitTest extends TestCase
{
    public function test_it_describes_the_hop_of_a_transfer(): void
    {
        // Arrange

        $transfer = new TransferStats(
            new Request('GET', 'https://localhost/api/start'),
            new Response(
                302,
                ['Location' => 'https://localhost/api/test-endpoint'],
            ),
        );

        // Act

        $hop = RedirectHopData::tryFromTransfer($transfer);

        // Assert

        $this->assertSame(
            expected: 'https://localhost/api/start',
            actual: $hop?->request->url,
        );

        $this->assertSame(
            expected: 302,
            actual: $hop->statusCode,
        );

        $this->assertSame(
            expected: 'Found',
            actual: $hop->statusText,
        );

        $this->assertSame(
            expected: ['https://localhost/api/test-endpoint'],
            actual: $hop->headers['Location'],
        );
    }

    public function test_it_returns_nothing_for_a_transfer_without_a_response(): void
    {
        // Arrange

        $transfer = new TransferStats(new Request('GET', 'https://localhost/api/start'));

        // Act

        $hop = RedirectHopData::tryFromTransfer($transfer);

        // Assert

        $this->assertNull($hop);
    }
}
