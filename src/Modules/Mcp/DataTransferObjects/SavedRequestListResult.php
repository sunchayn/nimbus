<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\RequestFile;
use Sunchayn\Nimbus\Modules\Workspace\ValueObjects\FolderPath;

/**
 * The request files of a listing, with every folder of the workspace.
 */
class SavedRequestListResult
{
    /**
     * @param  array<int, RequestFile>  $requestFiles
     * @param  array<int, FolderPath>  $folderPaths
     */
    public function __construct(
        public readonly array $requestFiles,
        public readonly array $folderPaths,
    ) {}
}
