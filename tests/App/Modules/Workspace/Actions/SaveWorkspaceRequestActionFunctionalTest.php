<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Workspace\Actions;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Workspace\Actions\SaveWorkspaceRequestAction;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\SavedRequest;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SaveWorkspaceRequestAction::class)]
#[CoversClass(WorkspaceException::class)]
class SaveWorkspaceRequestActionFunctionalTest extends TestCase
{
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

    public function test_it_creates_the_request_file_on_the_first_save(): void
    {
        // Arrange

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $requestFile = $action->execute(...$data);

        // Assert

        $this->assertFileExists("{$this->workspacePath}/requests/create-user.request.json");

        $this->assertSame(
            expected: ['version' => 1, 'folders' => [], 'requests' => ['' => ['request-1234']]],
            actual: $this->readManifest(),
        );

        $this->assertSame(
            expected: 'request-1234',
            actual: $requestFile->savedRequest->id,
        );
    }

    public function test_it_writes_two_space_indented_files_with_a_trailing_new_line(): void
    {
        // Arrange

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $action->execute(...$data);

        // Assert

        $contents = (string) file_get_contents("{$this->workspacePath}/requests/create-user.request.json");

        $this->assertStringContainsString(
            needle: "\n  \"id\": \"request-1234\",\n",
            haystack: $contents,
        );

        $this->assertStringContainsString(
            needle: "\n    {\n      \"key\": \"Accept\",",
            haystack: $contents,
        );

        $this->assertStringEndsWith(
            suffix: "}\n",
            string: $contents,
        );
    }

    public function test_it_updates_the_file_without_renaming_it(): void
    {
        // Arrange

        $saved = $this->saveRequest(
            $this->savedRequest(),
            hash: null,
        );

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(name: 'Register user'),
            hash: $saved->hash,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $updated = $action->execute(...$data);

        // Assert

        $this->assertNotSame(
            expected: $saved->hash,
            actual: $updated->hash,
        );

        $this->assertFileExists("{$this->workspacePath}/requests/create-user.request.json");

        $this->assertSame(
            expected: 'Register user',
            actual: $this->findRequest('request-1234')->savedRequest->name,
        );
    }

    public function test_it_gives_a_new_file_name_to_a_request_with_the_same_name(): void
    {
        // Arrange

        $this->saveRequest(
            $this->savedRequest(),
            hash: null,
        );

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(id: 'request-5678'),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $action->execute(...$data);

        // Assert

        $this->assertFileExists("{$this->workspacePath}/requests/create-user-2.request.json");
    }

    public function test_it_saves_a_new_request_in_a_folder(): void
    {
        // Arrange

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: null,
            folder: 'Users',
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $requestFile = $action->execute(...$data);

        // Assert

        $this->assertFileExists("{$this->workspacePath}/requests/users/create-user.request.json");

        $this->assertSame(
            expected: 'users',
            actual: (string) $requestFile->folder,
        );

        $this->assertSame(
            expected: 'requests/users/create-user.request.json',
            actual: $requestFile->relativeFilepath,
        );

        $this->assertNotSame(
            expected: '',
            actual: $requestFile->hash,
        );
    }

    public function test_it_keeps_an_existing_request_in_its_folder_on_save(): void
    {
        // Arrange

        $stored = $this->saveRequest(
            $this->savedRequest(),
            hash: null,
            folder: 'users',
        );

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: $stored->hash,
            folder: 'elsewhere',
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $action->execute(...$data);

        // Assert

        $this->assertFileExists("{$this->workspacePath}/requests/users/create-user.request.json");
        $this->assertFileDoesNotExist("{$this->workspacePath}/requests/elsewhere/create-user.request.json");
    }

    public function test_it_lists_new_requests_at_the_end_of_their_folder(): void
    {
        // Arrange

        $this->saveRequest(
            $this->savedRequest(
                'b',
                'Beta',
            ),
            hash: null,
        );

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(
                'a',
                'Alpha',
            ),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $action->execute(...$data);

        // Assert

        $this->assertSame(
            expected: ['b', 'a'],
            actual: $this->listRequestIds(),
        );

        $this->assertSame(
            expected: ['' => ['b', 'a']],
            actual: $this->readManifest()['requests'],
        );
    }

    public function test_it_waits_for_another_process_and_then_writes_on_the_fresh_state(): void
    {
        // Arrange

        $process = $this->holdTheLockInAnotherProcess(milliseconds: 600);

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        $started = hrtime(true);

        // Act

        $requestFile = $action->execute(...$data);

        // Assert

        $waited = (hrtime(true) - $started) / 1_000_000;

        $this->assertGreaterThanOrEqual(
            300,
            $waited,
        );

        $this->assertSame(
            expected: 'request-1234',
            actual: $requestFile->savedRequest->id,
        );

        $this->assertSame(
            expected: 'request-1234',
            actual: $this->findRequest('request-1234')->savedRequest->id,
        );

        $this->closeLockProcess($process);
    }

    public function test_it_refuses_to_overwrite_a_file_changed_since_it_was_loaded(): void
    {
        // Arrange

        $this->saveRequest(
            $this->savedRequest(),
            hash: null,
        );

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(name: 'Other'),
            hash: 'stale',
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Assert

        $this->expectException(WorkspaceException::class);
        $this->expectExceptionMessage('changed on disk');

        // Act

        $action->execute(...$data);
    }

    public function test_it_refuses_to_overwrite_an_existing_file_without_a_hash(): void
    {
        // Arrange

        $this->saveRequest(
            $this->savedRequest(),
            hash: null,
        );

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(name: 'Other'),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Assert

        $this->expectException(WorkspaceException::class);
        $this->expectExceptionMessage('changed on disk');

        // Act

        $action->execute(...$data);
    }

    public function test_it_refuses_a_hash_for_a_file_that_does_not_exist(): void
    {
        // Arrange

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: 'some-hash',
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Assert

        $this->expectException(WorkspaceException::class);
        $this->expectExceptionMessage('changed on disk');

        // Act

        $action->execute(...$data);
    }

    public function test_it_refuses_a_file_larger_than_one_megabyte(): void
    {
        // Arrange

        $savedRequest = $this->savedRequest(bodyContent: str_repeat('a', 1_100_000));

        $data = $this->saveArguments(
            savedRequest: $savedRequest,
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        try {
            $action->execute(...$data);
        } catch (WorkspaceException $exception) {
        }

        // Assert

        $this->assertSame(
            expected: 413,
            actual: $exception->status,
        );

        $this->assertFileDoesNotExist("{$this->workspacePath}/requests/create-user.request.json");
    }

    public function test_it_scans_only_after_taking_the_lock(): void
    {
        // Arrange

        $scanSpy = $this->spyOnScanLockState();

        $data = $this->saveArguments(
            savedRequest: $this->savedRequest(),
            hash: null,
        );

        $action = resolve(SaveWorkspaceRequestAction::class);

        // Act

        $action->execute(...$data);

        // Assert

        $this->assertSame(
            expected: [true],
            actual: $scanSpy->lockedAtScan,
        );
    }

    /*
     * Generators.
     */

    private function saveArguments(SavedRequest $savedRequest, ?string $hash, ?string $folder = null): array
    {
        return [
            'savedRequest' => $savedRequest,
            'hash' => $hash,
            'folder' => FolderPath::from($folder),
        ];
    }
}
