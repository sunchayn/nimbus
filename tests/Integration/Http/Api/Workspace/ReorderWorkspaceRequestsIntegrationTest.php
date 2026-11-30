<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Workspace;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Api\Workspace\Controllers\ReorderWorkspaceRequestsController;
use Sunchayn\Nimbus\Http\Api\Workspace\Requests\ReorderWorkspaceRequestsRequest;
use Sunchayn\Nimbus\Modules\Workspace\Actions\ReorderWorkspaceRequestsAction;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ReorderWorkspaceRequestsController::class)]
#[CoversClass(ReorderWorkspaceRequestsRequest::class)]
class ReorderWorkspaceRequestsIntegrationTest extends TestCase
{
    use UsesTemporaryWorkspace;

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();

        parent::tearDown();
    }

    public function test_it_passes_the_folder_and_the_ids_to_the_action(): void
    {
        // Arrange

        $reorderWorkspaceRequestsActionSpy = $this->spy(ReorderWorkspaceRequestsAction::class);

        // Act

        $response = $this->putJson(
            route('nimbus.api.workspace.requests.order.update'),
            [
                'folder' => 'Users',
                'requests' => ['request-beta', 'request-alpha'],
            ],
        );

        // Assert

        $response->assertNoContent();

        $reorderWorkspaceRequestsActionSpy
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (FolderPath $folder, array $ids): bool {
                $this->assertSame(
                    expected: 'users',
                    actual: (string) $folder,
                );

                $this->assertSame(
                    expected: ['request-beta', 'request-alpha'],
                    actual: $ids,
                );

                return true;
            });
    }

    public function test_it_reorders_the_root_folder_when_no_folder_is_given(): void
    {
        // Arrange

        $reorderWorkspaceRequestsActionSpy = $this->spy(ReorderWorkspaceRequestsAction::class);

        // Act

        $this->putJson(
            route('nimbus.api.workspace.requests.order.update'),
            ['requests' => ['request-beta']],
        );

        // Assert

        $reorderWorkspaceRequestsActionSpy
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (FolderPath $folder, array $ids): bool {
                $this->assertTrue($folder->isRoot());

                return true;
            });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_it_rejects_an_invalid_payload(array $payload, string $field): void
    {
        // Arrange

        $reorderWorkspaceRequestsActionSpy = $this->spy(ReorderWorkspaceRequestsAction::class);

        // Act

        $response = $this->putJson(
            route('nimbus.api.workspace.requests.order.update'),
            $payload,
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $reorderWorkspaceRequestsActionSpy->shouldNotHaveReceived('execute');
    }

    public static function invalidPayloads(): Generator
    {
        yield 'requests are missing' => [
            'payload' => ['folder' => ''],
            'field' => 'requests',
        ];

        yield 'requests are empty' => [
            'payload' => ['folder' => '', 'requests' => []],
            'field' => 'requests',
        ];

        yield 'requests are too many' => [
            'payload' => ['folder' => '', 'requests' => array_fill(0, 1001, 'request-1234')],
            'field' => 'requests',
        ];

        yield 'a request id is too long' => [
            'payload' => ['folder' => '', 'requests' => [str_repeat('a', 101)]],
            'field' => 'requests.0',
        ];

        yield 'folder has no letter or number' => [
            'payload' => ['folder' => '!!!', 'requests' => ['request-1234']],
            'field' => 'folder',
        ];

        yield 'folder is nested too deep' => [
            'payload' => ['folder' => 'a/b/c/d/e/f', 'requests' => ['request-1234']],
            'field' => 'folder',
        ];
    }

    public function test_it_reports_a_folder_that_does_not_exist(): void
    {
        // Arrange

        $reorderWorkspaceRequestsActionMock = $this->mock(ReorderWorkspaceRequestsAction::class);

        // Anticipate

        $reorderWorkspaceRequestsActionMock
            ->shouldReceive('execute')
            ->andThrow(WorkspaceException::folderNotFound('missing'));

        // Act

        $response = $this->putJson(
            route('nimbus.api.workspace.requests.order.update'),
            [
                'folder' => 'missing',
                'requests' => ['request-1234'],
            ],
        );

        // Assert

        $response
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'The folder `missing` does not exist in the workspace.',
            ]);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->enableWorkspace();

        $this->saveRequest(
            $this->savedRequest(
                id: 'request-alpha',
                name: 'Alpha',
            ),
            hash: null,
        );

        $this->saveRequest(
            $this->savedRequest(
                id: 'request-bravo',
                name: 'Bravo',
            ),
            hash: null,
        );

        // Act

        $response = $this->putJson(
            route('nimbus.api.workspace.requests.order.update'),
            [
                'folder' => '',
                'requests' => ['request-bravo', 'request-alpha'],
            ],
        );

        // Assert

        $response->assertNoContent();

        $this->assertSame(
            expected: ['request-bravo', 'request-alpha'],
            actual: $this->listRequestIds(),
        );
    }
}
