<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Workspace\Actions;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Workspace\Actions\CreateWorkspaceFolderAction;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(CreateWorkspaceFolderAction::class)]
class CreateWorkspaceFolderActionFunctionalTest extends TestCase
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

    public function test_it_creates_nested_folders_from_slugs(): void
    {
        // Arrange

        $folder = FolderPath::from('Users / Admin Area');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Act

        $created = $action->execute(folder: $folder);

        // Assert

        $this->assertSame(
            expected: 'users/admin-area',
            actual: (string) $created,
        );

        $this->assertDirectoryExists("{$this->workspacePath}/requests/users/admin-area");

        $this->assertSame(
            expected: ['users', 'users/admin-area'],
            actual: $this->listFolders(),
        );
    }

    public function test_it_puts_a_new_folder_at_the_end(): void
    {
        // Arrange

        mkdir("{$this->workspacePath}/requests/b", 0755, true);

        mkdir("{$this->workspacePath}/requests/c", 0755, true);

        $folder = FolderPath::from('a');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Act

        $action->execute(folder: $folder);

        // Assert

        $this->assertSame(
            expected: ['b', 'c', 'a'],
            actual: $this->listFolders(),
        );
    }

    public function test_it_adds_every_new_folder_of_a_path_to_the_manifest(): void
    {
        // Arrange

        $folder = FolderPath::from('users/admin');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Act

        $action->execute(folder: $folder);

        // Assert

        $this->assertSame(
            expected: ['' => ['users'], 'users' => ['admin']],
            actual: $this->readManifest()['folders'],
        );
    }

    public function test_it_keeps_the_folder_when_it_already_exists(): void
    {
        // Arrange

        $this->createFolder('users');

        $folder = FolderPath::from('users');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Act

        $created = $action->execute(folder: $folder);

        // Assert

        $this->assertSame(
            expected: 'users',
            actual: (string) $created,
        );

        $this->assertSame(
            expected: ['users'],
            actual: $this->listFolders(),
        );

        $this->assertSame(
            expected: ['' => ['users']],
            actual: $this->readManifest()['folders'],
        );
    }

    public function test_it_cannot_leave_the_requests_folder_through_a_folder_name(): void
    {
        // Arrange

        $folder = FolderPath::from('../../escaped/./..\\up');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Act

        $created = $action->execute(folder: $folder);

        // Assert

        $this->assertSame(
            expected: 'escaped/up',
            actual: (string) $created,
        );

        $this->assertDirectoryExists("{$this->workspacePath}/requests/escaped/up");
        $this->assertDirectoryDoesNotExist(base_path('escaped'));
    }

    public function test_it_refuses_the_root_folder(): void
    {
        // Arrange

        $folder = FolderPath::from('../..');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Assert

        $this->expectException(WorkspaceException::class);
        $this->expectExceptionMessage('The folder name is empty');

        // Act

        $action->execute(folder: $folder);
    }

    public function test_it_scans_only_after_taking_the_lock(): void
    {
        // Arrange

        $scanSpy = $this->spyOnScanLockState();

        $folder = FolderPath::from('users');

        $action = resolve(CreateWorkspaceFolderAction::class);

        // Act

        $action->execute(folder: $folder);

        // Assert

        $this->assertSame(
            expected: [true],
            actual: $scanSpy->lockedAtScan,
        );
    }
}
