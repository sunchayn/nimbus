<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Mcp\Config\Tools;

use Mcp\Schema\Tool;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\ListApplicationsAction;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationDescription;

class ListApplicationsTool extends NimbusTool
{
    public function __construct(
        private readonly ListApplicationsAction $listApplicationsAction,
    ) {}

    public function definition(): Tool
    {
        return self::defineTool(
            name: 'nimbus_list_applications',
            description: 'Lists the applications Nimbus knows, with their routes prefix, auth guard, route extraction strategy, and global headers. Headers under `generated` map a name to a generator alias. Use a key as `application` in the route tools.',
            properties: [],
            annotations: self::readOnly(),
        );
    }

    protected function handle(array $arguments): array
    {
        $applicationDescriptions = $this->listApplicationsAction->execute();

        return [
            'applications' => array_map(
                $this->summarize(...),
                $applicationDescriptions,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(ApplicationDescription $applicationDescription): array
    {
        return [
            'key' => $applicationDescription->key,
            'name' => $applicationDescription->name,
            'routesPrefix' => $applicationDescription->routesPrefix,
            'versioned' => $applicationDescription->versioned,
            'extractionStrategy' => $applicationDescription->extractionStrategy->value,
            'authGuard' => $applicationDescription->authGuard,
            'specialAuthInjector' => $applicationDescription->specialAuthInjector,
            'globalHeaders' => $applicationDescription->globalHeaders->toArray(),
            'default' => $applicationDescription->isDefault,
        ];
    }
}
