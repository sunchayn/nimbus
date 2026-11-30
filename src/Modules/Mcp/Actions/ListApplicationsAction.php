<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\Actions;

use Illuminate\Contracts\Config\Repository;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationDescription;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ApplicationGlobalHeaders;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Mcp\Services\ApplicationScope;

/**
 * Lists the applications that routes can be listed from and requests can be sent to.
 *
 * @final
 */
class ListApplicationsAction
{
    public function __construct(
        private readonly ApplicationScope $applicationScope,
        private readonly Repository $repository,
    ) {}

    /**
     * @return list<ApplicationDescription>
     *
     * @throws McpToolException
     */
    public function execute(): array
    {
        $defaultApplication = (string) $this->repository->get('nimbus.default_application');

        return array_map(
            fn (string $key): ApplicationDescription => $this->describe(key: $key, isDefault: $key === $defaultApplication),
            $this->applicationScope->listKeys(),
        );
    }

    /**
     * @throws McpToolException
     */
    private function describe(string $key, bool $isDefault): ApplicationDescription
    {
        return $this->applicationScope->run(
            $key,
            fn (ActiveApplicationResolver $resolver): ApplicationDescription => new ApplicationDescription(
                key: $key,
                name: (string) $this->repository->get("nimbus.applications.{$key}.name", $key),
                routesPrefix: $resolver->getRoutesPrefix(),
                versioned: $resolver->isVersioned(),
                extractionStrategy: $resolver->getRouteExtractionStrategy(),
                authGuard: $resolver->getAuthGuard(),
                specialAuthInjector: $resolver->getSpecialAuthInjector(),
                globalHeaders: ApplicationGlobalHeaders::fromResolver($resolver),
                isDefault: $isDefault,
            ),
        );
    }
}
