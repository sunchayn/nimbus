<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Workspace;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Api\Workspace\Controllers\MoveWorkspaceRequestController;
use Sunchayn\Nimbus\Http\Api\Workspace\Requests\MoveWorkspaceRequestRequest;
use Sunchayn\Nimbus\Modules\Workspace\Actions\MoveWorkspaceRequestAction;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(MoveWorkspaceRequestController::class)]
#[CoversClass(MoveWorkspaceRequestRequest::class)]
class MoveWorkspaceRequestIntegrationTest extends TestCase
{
    use UsesTemporaryWorkspace;

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();

        parent::tearDown();
    }

    public function test_it_passes_the_input_to_the_action(): void
    {
        // Arrange

        $moveWorkspaceRequestActionMock = $this->mock(MoveWorkspaceRequestAction::class);

        // Anticipate

        $moveWorkspaceRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                $this->requestFile($this->savedRequest()),
            );

        // Act

        $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-1234',
            ),
            [
                'folder' => 'archive',
                'name' => 'Old user',
                'hash' => 'a1b2c3d4e5f6a7b8',
            ],
        );

        // Assert

        $moveWorkspaceRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $id, ?FolderPath $folder, ?string $name, ?string $hash): bool {
                $this->assertSame(
                    expected: 'request-1234',
                    actual: $id,
                );

                $this->assertSame(
                    expected: 'archive',
                    actual: (string) $folder,
                );

                $this->assertSame(
                    expected: 'Old user',
                    actual: $name,
                );

                $this->assertSame(
                    expected: 'a1b2c3d4e5f6a7b8',
                    actual: $hash,
                );

                return true;
            });
    }

    public function test_it_keeps_the_folder_and_the_name_when_none_are_given(): void
    {
        // Arrange

        $moveWorkspaceRequestActionMock = $this->mock(MoveWorkspaceRequestAction::class);

        // Anticipate

        $moveWorkspaceRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                $this->requestFile($this->savedRequest()),
            );

        // Act

        $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-1234',
            ),
            ['hash' => 'a1b2c3d4e5f6a7b8'],
        );

        // Assert

        $moveWorkspaceRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $id, ?FolderPath $folder, ?string $name, ?string $hash): bool {
                $this->assertNull($folder);
                $this->assertNull($name);

                return true;
            });
    }

    public function test_it_moves_to_the_root_folder_when_the_folder_is_empty(): void
    {
        // Arrange

        $moveWorkspaceRequestActionMock = $this->mock(MoveWorkspaceRequestAction::class);

        // Anticipate

        $moveWorkspaceRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                $this->requestFile($this->savedRequest()),
            );

        // Act

        $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-1234',
            ),
            [
                'folder' => '',
                'hash' => 'a1b2c3d4e5f6a7b8',
            ],
        );

        // Assert

        $moveWorkspaceRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $id, ?FolderPath $folder, ?string $name, ?string $hash): bool {
                $this->assertNotNull($folder);
                $this->assertTrue($folder->isRoot());

                return true;
            });
    }

    public function test_it_returns_the_moved_request_and_its_hash(): void
    {
        // Arrange

        $requestFile = $this->requestFile(
            $this->savedRequest(),
            hash: 'f6e5d4c3b2a1f6e5',
            folder: 'archive',
        );

        $moveWorkspaceRequestActionMock = $this->mock(MoveWorkspaceRequestAction::class);

        // Anticipate

        $moveWorkspaceRequestActionMock
            ->shouldReceive('execute')
            ->andReturn(
                $requestFile,
            );

        // Act

        $response = $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-1234',
            ),
            [
                'folder' => 'archive',
                'hash' => 'a1b2c3d4e5f6a7b8',
            ],
        );

        // Assert

        $response
            ->assertOk()
            ->assertExactJson($requestFile->toArray());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_it_rejects_an_invalid_payload(array $payload, string $field): void
    {
        // Arrange

        $moveWorkspaceRequestActionSpy = $this->spy(MoveWorkspaceRequestAction::class);

        // Act

        $response = $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-1234',
            ),
            $payload,
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $moveWorkspaceRequestActionSpy->shouldNotHaveReceived('execute');
    }

    public static function invalidPayloads(): Generator
    {
        yield 'hash is missing' => [
            'payload' => ['folder' => 'archive'],
            'field' => 'hash',
        ];

        yield 'hash is too long' => [
            'payload' => ['hash' => str_repeat('a', 65)],
            'field' => 'hash',
        ];

        yield 'name is too long' => [
            'payload' => ['name' => str_repeat('a', 121), 'hash' => 'a1b2c3d4e5f6a7b8'],
            'field' => 'name',
        ];

        yield 'folder has no letter or number' => [
            'payload' => ['folder' => '!!!', 'hash' => 'a1b2c3d4e5f6a7b8'],
            'field' => 'folder',
        ];

        yield 'folder is nested too deep' => [
            'payload' => ['folder' => 'a/b/c/d/e/f', 'hash' => 'a1b2c3d4e5f6a7b8'],
            'field' => 'folder',
        ];
    }

    public function test_it_reports_a_request_that_does_not_exist(): void
    {
        // Arrange

        $moveWorkspaceRequestActionMock = $this->mock(MoveWorkspaceRequestAction::class);

        // Anticipate

        $moveWorkspaceRequestActionMock
            ->shouldReceive('execute')
            ->andThrow(WorkspaceException::requestNotFound('request-9999'));

        // Act

        $response = $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-9999',
            ),
            [
                'folder' => 'archive',
                'hash' => 'a1b2c3d4e5f6a7b8',
            ],
        );

        // Assert

        $response
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'The request `request-9999` does not exist in the workspace.',
            ]);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        $this->enableWorkspace();

        $requestFile = $this->saveRequest(
            $this->savedRequest(),
            hash: null,
        );

        // Act

        $response = $this->putJson(
            route(
                'nimbus.api.workspace.requests.location.update',
                'request-1234',
            ),
            [
                'folder' => 'archive',
                'name' => 'Old user',
                'hash' => $requestFile->hash,
            ],
        );

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: 'Old user',
            actual: $response->json('request.name'),
        );

        $this->assertFileExists("{$this->workspacePath}/requests/archive/old-user.request.json");

        $this->assertFileDoesNotExist($requestFile->filepath);
    }
}
