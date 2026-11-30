<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

use Sunchayn\Nimbus\Modules\Config\Enums\RoutesProcessingStrategyEnum;

/**
 * The settings of one configured application, as they apply when it is active.
 */
class ApplicationDescription
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $routesPrefix,
        public readonly bool $versioned,
        public readonly RoutesProcessingStrategyEnum $extractionStrategy,
        public readonly string $authGuard,
        public readonly ?string $specialAuthInjector,
        public readonly ApplicationGlobalHeaders $globalHeaders,
        public readonly bool $isDefault,
    ) {}
}
