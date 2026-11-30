<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Mcp\Workspace\Tools;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Mcp\Workspace\Tools\ListSavedRequestsTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ListSavedRequestsAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\SavedRequestListResult;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Tests\Support\Concerns\InteractsWithMcpServer;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListSavedRequestsTool::class)]
class ListSavedRequestsIntegrationTest extends TestCase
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

    public function test_it_passes_the_folder_to_the_list_requests_action(): void
    {
        // Arrange

        $listSavedRequestsActionMock = $this->mock(ListSavedRequestsAction::class);

        // Anticipate

        $listSavedRequestsActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new SavedRequestListResult(
                    requestFiles: [],
                    folderPaths: [],
                ),
            );

        // Act

        $this->callTool(
            name: 'nimbus_list_saved_requests',
            arguments: [
                'folder' => 'users',
            ],
        );

        // Assert

        $listSavedRequestsActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->with('users');
    }

    public function test_it_returns_the_listed_requests(): void
    {
        // Arrange

        $listSavedRequestsActionMock = $this->mock(ListSavedRequestsAction::class);

        // Anticipate

        $listSavedRequestsActionMock
            ->shouldReceive('execute')
            ->andReturn(
                new SavedRequestListResult(
                    requestFiles: [
                        $this->requestFile(
                            savedRequest: $this->savedRequest(id: 'request-1', name: 'Create user'),
                            folder: 'users',
                        ),
                    ],
                    folderPaths: [FolderPath::from('users')],
                ),
            );

        // Act

        $response = $this->callTool(name: 'nimbus_list_saved_requests');

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: [
                'count' => 1,
                'folders' => ['users'],
                'requests' => [
                    [
                        'id' => 'request-1',
                        'name' => 'Create user',
                        'method' => 'POST',
                        'endpoint' => '{{base_url}}/api/users',
                        'route' => 'users.store',
                        'file' => 'requests/users/create-user.request.json',
                        'folder' => 'users',
                    ],
                ],
            ],
            actual: $response->structuredContent(),
        );
    }

    public function test_it_reports_a_disabled_workspace_as_an_error(): void
    {
        // Arrange

        $listSavedRequestsActionMock = $this->mock(ListSavedRequestsAction::class);

        // Anticipate

        $listSavedRequestsActionMock
            ->shouldReceive('execute')
            ->andThrow(WorkspaceException::disabled());

        // Act

        $response = $this->callTool(name: 'nimbus_list_saved_requests');

        // Assert

        $response
            ->assertHasErrors()
            ->assertSee('INVALID_INPUT');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->saveRequest(
            savedRequest: $this->savedRequest(
                id: 'request-1',
                name: 'Create user',
            ),
            hash: null,
            folder: 'users',
        );

        // Act

        $response = $this->callTool(
            name: 'nimbus_list_saved_requests',
            arguments: [
                'folder' => 'users',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertSee('Create user');
    }
}
