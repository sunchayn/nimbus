<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Workspace\Resources;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Workspace\Resources\SavedRequestResource;
use Sunchayn\Nimbus\Modules\Workspace\Actions\ScanWorkspaceAction;
use Sunchayn\Nimbus\Modules\Workspace\Collections\WorkspaceEntriesCollection;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\ManifestFile;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\WorkspaceScanResult;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SavedRequestResource::class)]
class SavedRequestIntegrationTest extends TestCase
{
    use InteractsWithMcpServer;
    use UsesTemporaryWorkspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableWorkspace();
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();

        parent::tearDown();
    }

    public function test_it_reports_an_unknown_resource_as_an_error(): void
    {
        // Arrange

        $scanWorkspaceActionMock = $this->mock(ScanWorkspaceAction::class);

        $workspaceScanResult = new WorkspaceScanResult(
            manifest: new ManifestFile,
            entries: WorkspaceEntriesCollection::make([]),
        );

        // Anticipate

        $scanWorkspaceActionMock
            ->shouldReceive('execute')
            ->andReturn($workspaceScanResult);

        // Act

        $response = $this->readResource(uri: 'nimbus://workspace/requests/unknown');

        // Assert

        $scanWorkspaceActionMock->shouldHaveReceived('execute')->once();

        $response
            ->assertHasErrors()
            ->assertSee('does not exist in the workspace');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->saveRequest(
            savedRequest: $this->savedRequest(id: 'request-1'),
            hash: null,
        );

        // Act

        $response = $this->readResource(uri: 'nimbus://workspace/requests/request-1');

        // Assert

        $response
            ->assertOk()
            ->assertSee('{{base_url}}');
    }
}
