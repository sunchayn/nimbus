<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Workspace\ValueObjects;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\WorkspaceConfig;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryWorkspace;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(WorkspaceConfig::class)]
#[CoversClass(WorkspaceException::class)]
class WorkspaceConfigFunctionalTest extends TestCase
{
    use UsesTemporaryWorkspace;

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();

        parent::tearDown();
    }

    public function test_it_builds_the_paths_of_the_workspace_from_the_config(): void
    {
        // Arrange

        $this->enableWorkspace();

        $config = resolve(WorkspaceConfig::class);

        // Act & Assert

        $this->assertTrue($config->isEnabled());

        $this->assertSame(
            expected: $this->workspacePath,
            actual: $config->workspaceDirectory(),
        );

        $this->assertSame(
            expected: $this->workspacePath.'/nimbus.json',
            actual: $config->manifestPath(),
        );

        $this->assertSame(
            expected: $this->workspacePath.'/requests',
            actual: $config->requestsDirectory(),
        );

        $this->assertSame(
            expected: $this->workspacePath.'/requests',
            actual: $config->folderDirectory(FolderPath::root()),
        );

        $this->assertSame(
            expected: $this->workspacePath.'/requests/users/admin',
            actual: $config->folderDirectory(FolderPath::from('users/admin')),
        );
    }

    public function test_it_finds_the_folder_and_the_relative_path_of_a_file(): void
    {
        // Arrange

        $this->enableWorkspace();

        $config = resolve(WorkspaceConfig::class);

        $file = $this->workspacePath.'/requests/users/admin/create.request.json';

        // Act & Assert

        $this->assertSame(
            expected: 'users/admin',
            actual: (string) $config->folderOf($file),
        );

        $this->assertTrue($config->folderOf($this->workspacePath.'/requests/create.request.json')->isRoot());

        $this->assertSame(
            expected: 'requests/users/admin/create.request.json',
            actual: $config->relativeFilepath($file),
        );
    }

    public function test_it_refuses_the_root_when_disabled(): void
    {
        // Arrange

        config()->set(
            'nimbus.workspace.enabled',
            false,
        );

        $config = resolve(WorkspaceConfig::class);

        // Act & Assert

        $this->assertFalse($config->isEnabled());

        $this->expectException(WorkspaceException::class);

        $config->workspaceDirectory();
    }
}
