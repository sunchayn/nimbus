<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Workspace;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Http\Api\Workspace\Controllers\ListWorkspaceController;
use Sunchayn\Nimbus\Http\Api\Workspace\Resources\WorkspaceRequestResource;
use Sunchayn\Nimbus\Http\Api\Workspace\Resources\WorkspaceResource;
use Sunchayn\Nimbus\Modules\Workspace\Actions\ScanWorkspaceAction;
use Sunchayn\Nimbus\Modules\Workspace\Collections\WorkspaceEntriesCollection;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\ManifestFile;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\SavedRequest;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\WorkspaceEntry;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\WorkspaceScanResult;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListWorkspaceController::class)]
#[CoversClass(WorkspaceResource::class)]
#[CoversClass(WorkspaceRequestResource::class)]
class ListWorkspaceIntegrationTest extends TestCase
{
    use UsesTemporaryWorkspace;

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();

        parent::tearDown();
    }

    public function test_it_lists_the_folders_and_the_request_summaries(): void
    {
        // Arrange

        $this->enableWorkspace();

        $requestFile = $this->requestFile(
            $this->savedRequest(),
            hash: 'a1b2c3d4e5f6a7b8',
            folder: 'users',
        );

        $scanWorkspaceActionMock = $this->mock(ScanWorkspaceAction::class);

        // Anticipate

        $scanWorkspaceActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new WorkspaceScanResult(
                    manifest: new ManifestFile,
                    entries: WorkspaceEntriesCollection::make([
                        WorkspaceEntry::folder(FolderPath::from('users')),
                        WorkspaceEntry::request($requestFile),
                    ]),
                ),
            );

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response
            ->assertOk()
            ->assertExactJson([
                'folders' => ['users'],
                'requests' => [
                    [
                        'id' => 'request-1234',
                        'name' => 'Create user',
                        'method' => 'POST',
                        'endpoint' => '{{base_url}}/api/users',
                        'route' => 'users.store',
                        'file' => 'requests/users/create-user.request.json',
                        'folder' => 'users',
                        'hash' => 'a1b2c3d4e5f6a7b8',
                    ],
                ],
                'unreadable' => [],
            ]);

        $scanWorkspaceActionMock->shouldHaveReceived('execute')->once();
    }

    public function test_it_lists_nothing_for_an_empty_workspace(): void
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

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response
            ->assertOk()
            ->assertExactJson([
                'folders' => [],
                'requests' => [],
                'unreadable' => [],
            ]);

        $scanWorkspaceActionMock->shouldHaveReceived('execute')->once();
    }

    public function test_it_keeps_the_order_of_the_entries(): void
    {
        // Arrange

        $this->enableWorkspace();

        $scanWorkspaceActionMock = $this->mock(ScanWorkspaceAction::class);

        // Anticipate

        $scanWorkspaceActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new WorkspaceScanResult(
                    manifest: new ManifestFile,
                    entries: WorkspaceEntriesCollection::make([
                        WorkspaceEntry::folder(FolderPath::from('zulu')),
                        WorkspaceEntry::folder(FolderPath::from('alpha')),
                        WorkspaceEntry::request($this->requestFile($this->savedRequest(id: 'request-2', name: 'Beta'))),
                        WorkspaceEntry::request($this->requestFile($this->savedRequest(id: 'request-1', name: 'Alpha'))),
                    ]),
                ),
            );

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: ['zulu', 'alpha'],
            actual: $response->json('folders'),
        );

        $this->assertSame(
            expected: ['request-2', 'request-1'],
            actual: $response->json('requests.*.id'),
        );
    }

    public function test_it_gives_an_empty_folder_and_a_null_route_for_a_request_at_the_root(): void
    {
        // Arrange

        $this->enableWorkspace();

        $savedRequest = SavedRequest::fromArray([
            'id' => 'request-1234',
            'name' => 'Ping',
            'method' => 'get',
            'endpoint' => '{{base_url}}/ping',
        ]);

        $workspaceScanResult = new WorkspaceScanResult(
            manifest: new ManifestFile,
            entries: WorkspaceEntriesCollection::make([
                WorkspaceEntry::request($this->requestFile($savedRequest)),
            ]),
        );

        $scanWorkspaceActionMock = $this->mock(ScanWorkspaceAction::class);

        // Anticipate

        $scanWorkspaceActionMock
            ->shouldReceive('execute')
            ->andReturn($workspaceScanResult);

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: '',
            actual: $response->json('requests.0.folder'),
        );

        $this->assertSame(
            expected: 'requests/ping.request.json',
            actual: $response->json('requests.0.file'),
        );

        $this->assertNull($response->json('requests.0.route'));
    }

    public function test_it_is_not_found_when_the_workspace_is_disabled(): void
    {
        // Arrange

        $scanWorkspaceActionMock = $this->mock(ScanWorkspaceAction::class);

        // Anticipate

        $scanWorkspaceActionMock
            ->shouldReceive('execute')
            ->andThrow(WorkspaceException::disabled());

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'The workspace is disabled.',
            ]);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->enableWorkspace();

        $this->createFolder('archive');

        $requestFile = $this->saveRequest(
            $this->savedRequest(),
            hash: null,
            folder: 'users',
        );

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response
            ->assertOk()
            ->assertExactJson([
                'folders' => ['archive', 'users'],
                'requests' => [
                    [
                        'id' => 'request-1234',
                        'name' => 'Create user',
                        'method' => 'POST',
                        'endpoint' => '{{base_url}}/api/users',
                        'route' => 'users.store',
                        'file' => 'requests/users/create-user.request.json',
                        'folder' => 'users',
                        'hash' => $requestFile->hash,
                    ],
                ],
                'unreadable' => [],
            ]);
    }

    public function test_it_reports_a_request_file_of_a_newer_format_without_failing(): void
    {
        // Arrange

        $this->enableWorkspace();

        $this->saveRequest(
            $this->savedRequest(),
            hash: null,
        );

        $newerFile = "{$this->workspacePath}/requests/newer.request.json";

        file_put_contents(
            $newerFile,
            json_encode(['version' => 2, 'id' => 'newer', 'name' => 'Newer']),
        );

        // Act

        $response = $this->getJson(route('nimbus.api.workspace.index'));

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: ['request-1234'],
            actual: $response->json('requests.*.id'),
        );

        $this->assertSame(
            expected: [
                [
                    'file' => 'requests/newer.request.json',
                    'message' => 'The request file uses format version 2, which this version of Nimbus cannot read. Update Nimbus to use it.',
                ],
            ],
            actual: $response->json('unreadable'),
        );

        $this->assertFileExists($newerFile);
    }
}
