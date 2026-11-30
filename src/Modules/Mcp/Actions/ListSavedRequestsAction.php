<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\Actions;

use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\SavedRequestListResult;
use Sunchayn\Nimbus\Modules\Workspace\Actions\ScanWorkspaceAction;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\RequestFile;
use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;

/** @final */
class ListSavedRequestsAction
{
    public function __construct(private readonly ScanWorkspaceAction $scanWorkspaceAction) {}

    /**
     * @throws WorkspaceException
     */
    public function execute(?string $folder = null): SavedRequestListResult
    {
        $workspace = $this->scanWorkspaceAction->execute();

        $folderPrefix = trim((string) $folder, '/');

        $requestFiles = $workspace
            ->entries
            ->requestFiles()
            ->filter(fn (RequestFile $requestFile): bool => $this->isInsideFolder(
                requestFile: $requestFile,
                folder: $folderPrefix,
            ))
            ->values()
            ->all();

        $folderPaths = $workspace
            ->entries
            ->folderPaths()
            ->values()
            ->all();

        return new SavedRequestListResult(
            requestFiles: $requestFiles,
            folderPaths: $folderPaths,
        );
    }

    private function isInsideFolder(RequestFile $requestFile, string $folder): bool
    {
        if ($folder === '') {
            return true;
        }

        $requestFolder = (string) $requestFile->folder;

        return $requestFolder === $folder || str_starts_with($requestFolder, "{$folder}/");
    }
}
