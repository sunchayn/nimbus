<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Console\Snapshot;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Console\Snapshot\ClearRoutesSnapshotCommand;
use Sunchayn\Nimbus\Modules\Routes\Services\Snapshot\ManifestManager;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryBasePath;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ClearRoutesSnapshotCommand::class)]
class ClearRoutesSnapshotIntegrationTest extends TestCase
{
    use UsesTemporaryBasePath;

    public function test_it_clears_all_snapshots(): void
    {
        // Arrange

        $manifestManagerSpy = $this->spy(ManifestManager::class);

        // Act

        $exitCode = $this->artisan('nimbus:snapshot:clear')->run();

        // Assert

        $this->assertSame(
            expected: 0,
            actual: $exitCode,
        );

        $manifestManagerSpy->shouldHaveReceived('clearAll')->once();
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->useTemporaryBasePath();

        // Act & Assert

        $this->artisan('nimbus:snapshot:clear')
            ->expectsOutput('Nimbus routes snapshots cleared.')
            ->assertSuccessful();
    }
}
