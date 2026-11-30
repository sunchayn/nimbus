<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Mcp\Workspace\Tools;

use Mcp\Schema\Tool;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ListSavedRequestsAction;
use Sunchayn\Nimbus\Modules\Workspace\DataTransferObjects\RequestFile;

class ListSavedRequestsTool extends NimbusTool
{
    public function __construct(
        private readonly ListSavedRequestsAction $listSavedRequestsAction,
    ) {}

    public function definition(): Tool
    {
        return self::defineTool(
            name: 'nimbus_list_saved_requests',
            description: 'Lists the requests saved in the Nimbus workspace. It fails when the workspace is off.',
            properties: [
                'folder' => self::stringProperty('Only list the requests in this folder and its subfolders.'),
            ],
            annotations: self::readOnly(),
        );
    }

    protected function handle(array $arguments): array
    {
        $savedRequestListResult = $this->listSavedRequestsAction->execute(
            folder: self::readOptionalString(arguments: $arguments, key: 'folder'),
        );

        return [
            'count' => count($savedRequestListResult->requestFiles),
            'folders' => array_map(strval(...), $savedRequestListResult->folderPaths),
            'requests' => array_map($this->summarize(...), $savedRequestListResult->requestFiles),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(RequestFile $requestFile): array
    {
        return [
            'id' => $requestFile->savedRequest->id,
            'name' => $requestFile->savedRequest->name,
            'method' => $requestFile->savedRequest->method,
            'endpoint' => $requestFile->savedRequest->endpoint,
            'route' => $requestFile->savedRequest->route,
            'file' => $requestFile->relativeFilepath,
            'folder' => (string) $requestFile->folder,
        ];
    }
}
