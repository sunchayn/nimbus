---
description: "Schema building turns validation rules into a JSON schema that the UI uses for the body editor, live validation and auto fill."
---

# Schema building

Schema building turns validation rules into a JSON schema that the UI uses for the body editor, live validation and auto fill. The same value objects describe response shapes.

## Rules to schema

<Flow label="Rules to schema">
    <FlowStep title="Laravel rules" code="Ruleset">Produced by an extraction strategy.</FlowStep>
    <FlowStep title="Build the tree" code="SchemaBuilder">Turns paths such as user.name or tags.* into objects and arrays.</FlowStep>
    <FlowStep title="Map each field" code="RuleToSchemaMapper">Small processors handle enums, formats, lookups, conditions and rule objects.</FlowStep>
    <FlowStep title="Create the property" code="PropertyBuilder">One value object for each type.</FlowStep>
    <FlowStep title="Mark file fields" code="BinaryContentInferrer" />
    <FlowStep title="Schema" code="Schema">Carries hints and an optional extraction error.</FlowStep>
</Flow>

The processors live in `Services/RulesMapper/Processors`.

Labels from the `attributes()` method of a Form Request and keys added in `prepareForValidation()` are read by `ReadFormRequestHooksAction`. A merged key becomes optional.

## Response shapes

The UI asks for the shape of a response through the response shape endpoint.

<Flow label="Response shapes">
    <FlowStep title="Response shape endpoint" code="ResponseSchemaExtractor" />
    <FlowBranch is-ordered label="Tried in this order until one applies">
        <FlowStep title="Paginated collection" code="PaginatedResourceCollectionStrategy" />
        <FlowStep title="JSON resource" code="JsonResourceStrategy" />
        <FlowStep title="Data object" code="SpatieDataObjectResponseStrategy" />
        <FlowStep title="Raw JSON" code="RawJsonResponseStrategy" />
    </FlowBranch>
    <FlowStep title="Response schema" />
</Flow>

The resource strategies read the `toArray()` body through the AST. Where possible they guess the Eloquent model, from the docblock or the resource name, to take column types from the database.

When no strategy applies, `InferSchemaFromArrayAction` builds the schema from the real response body that the UI sends.

## Adding a rule processor

1. Add a class in `Services/RulesMapper/Processors`.
2. Call it from `RuleToSchemaMapper`.
3. Cover it with a functional test that feeds rules and asserts the mapped property.

Previous step is [route extraction](/contributing/how-nimbus-works/route-extraction).
