---
description: "Route extraction turns the routes of the host app into a list of endpoints with a request schema."
---

# Route extraction

Route extraction turns the routes of the host app into a list of endpoints with a request schema. The UI shows this list in the route explorer.

The rule that shapes this flow is simple. Nimbus reads the source of the host app through the AST modules and does not run host code to learn about it.

## The flow

<Flow label="Route extraction">
    <FlowStep title="Routes endpoint" code="ExtractRoutesAction">Asks the configured routes processor for the routes.</FlowStep>
    <FlowBranch label="Routes processor">
        <FlowStep title="Auto detect" code="AutoDetectRoutesProcessor">Reads the Laravel router.</FlowStep>
        <FlowStep title="OpenAPI" code="OpenAPISchemaRoutesProcessor">Reconciles a file with the detected routes.</FlowStep>
    </FlowBranch>
    <FlowStep title="Filter the routes" code="ExtractApplicationRoutesAction">Keeps the routes under the prefix and drops the ignored ones.</FlowStep>
    <FlowStep title="Check the action" code="ExtractableRouteFactory">Closures get an empty schema.</FlowStep>
    <FlowBranch is-ordered label="Request schema, tried in this order until one applies">
        <FlowStep title="Form Request" code="FormRequestStrategy" />
        <FlowStep title="Data object" code="SpatieDataObjectStrategy" />
        <FlowStep title="Inline validation" code="InlineRequestValidatorStrategy" />
    </FlowBranch>
    <FlowStep title="Add query keys">For GET routes, keys read by the controller become optional properties.</FlowStep>
    <FlowStep title="Add metadata" code="ExtractRouteMetadataAction">Name, middleware, auth hint and throttle.</FlowStep>
    <FlowStep title="Extracted route" code="ExtractedRoute" />
</Flow>

A broken route definition throws `InvalidRouteDefinitionException`. A failure while reading one route is logged and does not stop the list. The route stays in it with an empty schema and a `RulesExtractionError`, which the UI shows as the extraction error of that route.

## Where the AST fits

The `Ast` module wraps PhpParser. `ClassQuery` and `MethodQuery` load a class file and answer questions such as the return value of a method or the docblock of a class. Strategies use them to read a `rules()` array, an inline validator array or a resource body as syntax.

A Form Request is the one place with a fast path. The strategy reads the class and calls `rules()` on it. If that call throws, for example because the rules use `$this->user()`, the strategy falls back to the AST and records a `RulesExtractionError` on the schema. Keep new strategies on the AST first.

## Adding a strategy

1. Add a class that implements `RequestSchemaStrategyContract` in `src/Modules/Extractor/Services/Request/Strategies`.
2. Return a `Schema`, or `null` when the strategy does not apply.
3. Register it in the constructor of `RequestSchemaExtractor`. The order is the priority.
4. Test it with a controller fixture under `tests/App/Modules/Extractor`.

The next step is [schema building](/contributing/how-nimbus-works/schema-building). Large apps can store the result with the [routes snapshot](/contributing/how-nimbus-works/routes-snapshot).
