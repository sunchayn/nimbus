<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Extractor\Services\Request\Strategies;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use ReflectionNamedType;
use ReflectionParameter;
use Sunchayn\Nimbus\Modules\Ast\Queries\ClassQuery;
use Sunchayn\Nimbus\Modules\Extractor\Actions\ReadFormRequestHooksAction;
use Sunchayn\Nimbus\Modules\Extractor\Services\Request\Contracts\RequestSchemaStrategyContract;
use Sunchayn\Nimbus\Modules\Extractor\Services\Request\Strategies\Concerns\ResolvesRouteParameters;
use Sunchayn\Nimbus\Modules\Schemas\Collections\Ruleset;
use Sunchayn\Nimbus\Modules\Schemas\Services\Builders\SchemaBuilder;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Throwable;

/**
 * Extracts validation rules from Laravel Form Request classes.
 */
class FormRequestStrategy implements RequestSchemaStrategyContract
{
    use ResolvesRouteParameters;

    public function __construct(
        private readonly SchemaBuilder $schemaBuilder,
        private readonly ReadFormRequestHooksAction $readFormRequestHooksAction,
    ) {}

    public function attempt(Route $route): ?Schema
    {
        $parameters = $this->getRouteParameters($route);

        $requestParameter = $this->findFormRequestParameter($parameters);

        if (! $requestParameter instanceof ReflectionParameter) {
            return null;
        }

        /** @var ReflectionNamedType $type */
        $type = $requestParameter->getType();

        /** @var class-string $requestClassName */
        $requestClassName = $type->getName();

        if (! method_exists($requestClassName, 'rules')) {
            return null;
        }

        try {
            $instance = new $requestClassName;

            $rules = Ruleset::fromLaravelRules($instance->rules());
            $error = null;
        } catch (Throwable $throwable) {
            // The request can fail to build, or rules() can fail on $this->user() or other context-dependent calls.
            // Fall back to static AST analysis to extract the rules' array shape without runtime context.
            $rules = $this->attemptGettingRulesShape($requestClassName);
            $error = new RulesExtractionError($throwable);
        }

        $formRequestHooksData = $this->readFormRequestHooksAction->execute($requestClassName);

        $schema = $this->schemaBuilder->buildSchemaFromRuleset(
            $this->makeMergedKeysOptional($rules, $formRequestHooksData->mergedKeys),
            $error,
            labels: $formRequestHooksData->labels,
            hints: $formRequestHooksData->authorizeReturnsFalse ? ['authorize() always returns false, so this request is rejected'] : [],
        );

        // A failed extraction is kept even when it found no rules, so the error is shown.
        return $schema->isEmpty() && ! $error instanceof RulesExtractionError ? null : $schema;
    }

    /**
     * A key added by prepareForValidation() is filled by the request itself.
     *
     * @param  string[]  $mergedKeys
     */
    private function makeMergedKeysOptional(Ruleset $rules, array $mergedKeys): Ruleset
    {
        return $rules->map(
            fn (array $fieldRules, string $field): array => in_array($field, $mergedKeys, true)
                ? [...$fieldRules, 'sometimes']
                : $fieldRules,
        );
    }

    /**
     * @param  ReflectionParameter[]  $parameters
     */
    private function findFormRequestParameter(array $parameters): ?ReflectionParameter
    {
        return $this->findChildOf($parameters, Request::class);
    }

    /**
     * @param  class-string  $requestClassName
     */
    private function attemptGettingRulesShape(string $requestClassName): Ruleset
    {
        $rules = ClassQuery::from($requestClassName)->method('rules')?->getConcreteReturnValue();

        if (is_array($rules)) {
            return Ruleset::fromLaravelRules($rules);
        }

        return Ruleset::empty();
    }
}
