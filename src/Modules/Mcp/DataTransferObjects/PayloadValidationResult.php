<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects;

/**
 * The errors of a request body checked against the schema of a route.
 */
class PayloadValidationResult
{
    /**
     * @param  list<array{path: string, rule: string, message: string}>  $errors
     */
    public function __construct(
        public readonly string $route,
        public readonly array $errors,
    ) {}

    /**
     * Determine if the body matches the schema.
     */
    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
