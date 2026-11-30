<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\Actions;

use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\PayloadValidationResult;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Modules\Schemas\Services\SchemaPayloadValidator;

/** @final */
class ValidatePayloadAction
{
    public function __construct(
        private readonly ExtractRoutesByApplicationAction $extractRoutesByApplicationAction,
        private readonly SchemaPayloadValidator $schemaPayloadValidator,
    ) {}

    /**
     * @param  array<array-key, mixed>  $body
     *
     * @throws McpToolException
     */
    public function execute(string $route, array $body, ?string $application = null): PayloadValidationResult
    {
        $extractedRoute = $this->extractRoutesByApplicationAction->execute(application: $application)->findRouteOrFail($route)->route;

        $errors = $this->schemaPayloadValidator->validate(
            $extractedRoute->schema->toJsonSchema(),
            $body,
        );

        return new PayloadValidationResult(
            route: $extractedRoute->id(),
            errors: $errors,
        );
    }
}
