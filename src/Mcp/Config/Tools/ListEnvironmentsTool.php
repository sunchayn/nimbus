<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Mcp\Config\Tools;

use Mcp\Schema\Tool;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\DataTransferObjects\EnvironmentData;

class ListEnvironmentsTool extends NimbusTool
{
    public function __construct(
        private readonly ActiveApplicationResolver $activeApplicationResolver,
    ) {}

    public function definition(): Tool
    {
        return self::defineTool(
            name: 'nimbus_list_environments',
            description: 'Lists the environments that requests can be sent to, with their base URLs.',
            properties: [],
            annotations: self::readOnly(),
        );
    }

    protected function handle(array $arguments): array
    {
        $environments = $this->activeApplicationResolver->getEnvironments();

        return [
            'environments' => array_map(
                static fn (EnvironmentData $environment): array => $environment->toArray(),
                $environments,
            ),
        ];
    }
}
