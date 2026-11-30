# Contributor Guide

Welcome to the Nimbus contributor guide. This document provides everything you need to understand Nimbus's architecture and contribute effectively.

---

## Table of Contents

**Understanding Nimbus**
- [Architecture Overview](#architecture-overview)
- [Core Concepts](#core-concepts)
- [Design Principles](#design-principles)

**Getting Started**
- [Development Environment Setup](#development-environment-setup)
- [Development Workflow](#development-workflow)
- [Testing Strategy](#testing-strategy)

**Contributing**
- [Contributing Process](#contributing-process)
- [Pull Request Guidelines](#pull-request-guidelines)

**Reference**
- [Coding Standards](#coding-standards)
- [Style Guides](#style-guides)
- [Design System](#design-system)
- [Architecture Rules](#architecture-rules)

---

## Architecture Overview

Nimbus follows a modular architecture that separates concerns into distinct, focused modules. The package automatically extracts validation schemas from Laravel routes and provides an interface for testing them.

### High-Level Architecture

```mermaid
%%{init: {'theme':'base', 'themeVariables': { 'primaryColor': '#ffffff', 'primaryTextColor': '#18181b', 'primaryBorderColor': '#d4d4d8', 'lineColor': '#71717a', 'secondaryColor': '#f4f4f5', 'tertiaryColor': '#e4e4e7'}}}%%
graph TB
    subgraph "Laravel Application"
        LaravelRoutes[Routes] --> LaravelControllers[Controllers]
        LaravelControllers -.-> ValidationRules[Inline Validation Rules]
        LaravelControllers -.-> FormRequests[Form Requests]
    end

    subgraph "Schema Initialization"
        RouteExtractor[Rules Extractor] -->|"Passes Normalized Rules"| SchemaBuilder[Schema Builder]
        SchemaBuilder ----->|"produces"| JSONSchema[JSON Schemas]
    end

    RouteExtractor -.->|"Inspects"| ValidationRules
    RouteExtractor -.->|"Inspects"| FormRequests
    RouteExtractor -.->|"reads"| LaravelRoutes

    subgraph "HTTP Client"
        VueFrontend[Vue Frontend \n <small>HTTP Client</small>]
        VueFrontend -->|Makes Request| RequestRelay[Request Relay]
        RequestRelay --> |"Builds"| HTTPResponses["Relay Response"] -->VueFrontend
    end

    JSONSchema --> VueFrontend

    style LaravelRoutes fill:#ffffff,stroke:#71717a,stroke-width:2px,color:#18181b
    style RouteExtractor fill:#f4f4f5,stroke:#71717a,stroke-width:2px,color:#18181b
    style SchemaBuilder fill:#e4e4e7,stroke:#71717a,stroke-width:2px,color:#18181b
    style VueFrontend fill:#d4d4d8,stroke:#71717a,stroke-width:2px,color:#18181b
    style RequestRelay fill:#a1a1aa,stroke:#71717a,stroke-width:2px,color:#ffffff
```

### Module Structure

#### Backend Modules

```
src/
├── Commands/              # Artisan commands
├── Http/                  # Controllers and middleware
├── Intellisenses/         # TypeScript interface generation
├── Mcp/                   # The MCP server, its tools, resources, prompts and HTTP transport
└── Modules/               # Core business logic
    ├── Config/            # Configuration enums and constants
    ├── Magic/             # Code that runs inside the target request (listeners, user injectors) and the toolbox tools
    ├── Mcp/               # Actions and services behind the MCP tools
    ├── Routes/            # Route extraction and normalization
    ├── Schemas/           # Schema generation and transformation
    ├── Relay/             # HTTP request relay and authorization
    └── Workspace/         # Request files saved in the host repository
```

**Module responsibilities:**

- **Config** - Application configuration, enums, and constants.
- **Magic** - Laravel aware behavior that acts inside the target request, such as transaction mode, the special authentication injectors, and URL signing for routes with the `signed` middleware.
- **Routes** - Extract and normalize Laravel routes and validation rules.
- **Schemas** - Transform validation rules into JSON schemas.
- **Mcp** - Actions and services behind the MCP tools, such as sending a request and storing it. See [MCP Application](#mcp-application).
- **Relay** - Forward HTTP requests and handle authentication.
- **Workspace** - Read and write request files in the host repository. It is made of value objects, DTOs and actions, with no service. See [Workspace Flow](#workspace-flow).
- **Intellisenses** - Generate TypeScript interfaces for backend entities.

#### MCP Application

MCP is its own application in `src/Mcp`, next to `src/Http` and `src/Console`. It holds no business logic. Modules never import from it.

| Path | Holds |
| --- | --- |
| `src/Mcp/Servers/` | The server, which registers the tools, the resource and the prompts |
| `src/Mcp/{Domain}/Tools/` | Tools. Resources and prompts have sibling folders |
| `src/Mcp/Http/` | The HTTP transport |
| `src/Mcp/NimbusTool.php` | The base tool with the shared error handling |

A tool calls an Action and builds the response from its result. `SendRequestAction` returns the response array itself, and `RunSavedRequestAction` returns it as it is. The `nimbus:mcp` command in `src/Console/Mcp` starts the same server over stdio.

#### Frontend Structure

```
resources/js/
├── app/                  # Application setup and initialization
├── components/           # Vue components
│   ├── base/             # Thin App wrappers over Nuxt UI (buttons, inputs)
│   ├── common/           # Shared components (modals, dropdowns)
│   ├── domain/           # Business logic components (request builder)
│   └── layout/           # Layout components (panels, navigation)
├── composables/          # Vue composables (reactive logic)
├── stores/               # Pinia stores (global state)
├── utils/                # Utility functions
└── interfaces/           # TypeScript interfaces
```

---

## Core Concepts

### Route Extraction Process

The route extraction process analyzes Laravel routes and extracts normalized validation schemas.

```mermaid
%%{init: {'theme':'base', 'themeVariables': { 'primaryColor': '#ffffff', 'primaryTextColor': '#18181b', 'primaryBorderColor': '#d4d4d8', 'lineColor': '#71717a', 'secondaryColor': '#f4f4f5', 'tertiaryColor': '#e4e4e7'}}}%%
flowchart TD
    LaravelRoutes[Laravel Routes] -->|"filter by prefix"| RouteFiltering[Route Filtering]
    RouteFiltering --> TransformRoute[Normalize Route into `ExtractableRoute` object]

    subgraph SchemaLoop["Loop over ExtractableRoute objects"]
        TransformRoute --> SchemaExtraction[Schema Extraction]
        SchemaExtraction -->|"find matching strategy"| StrategySelection[Strategy Selection]
        StrategySelection -->|"generate JSON schema"| SchemaGeneration[Schema Generation]
        SchemaGeneration --> JSONSchemaOutput[ExtractedRoute object Output]
    end

    RouteFiltering -..-> Fork1@{shape: "fork"}
    Fork1 --> PrefixFilter[Apply Prefix Filter]
    Fork1 --> IgnoredRoutesSub[Exclude Ignored Routes]

    style LaravelRoutes fill:#ffffff,stroke:#71717a,stroke-width:2px,color:#18181b
    style JSONSchemaOutput fill:#f4f4f5,stroke:#71717a,stroke-width:2px,color:#18181b
    style SchemaExtraction fill:#e4e4e7,stroke:#71717a,stroke-width:2px,color:#18181b
    style SchemaLoop fill:#f9fafb,stroke:#d4d4d8,stroke-dasharray: 4 2
```

**Key steps:**

1. **Route Filtering** - Filter routes by configured prefix, exclude ignored routes.
2. **Normalization** - Transform Laravel routes into `ExtractableRoute` objects.
3. **Strategy Selection** - Choose appropriate extraction strategy (Form Request vs inline validation).
4. **Schema Generation** - Convert validation rules to JSON schema.
5. **Output** - Produce `ExtractedRoute` objects with complete metadata.

**Route metadata:**

`ExtractRouteMetadataAction` fills the `metadata` of each `ExtractedRoute` in the same pass. It never runs host code.

- `middleware` is resolved through `Router::resolveMiddleware()`, so aliases and groups become class names.
- `auth` is `required` for known authentication middleware, `hint` for `can` and ability middleware only, and `none` otherwise. The hints are kept in `authHints`.
- `unknownGuards` lists the guards named by authentication middleware that `auth.guards` does not define. Guards are never resolved, because that throws for an undefined guard.
- `throttle` is the argument of the throttle middleware, such as `60,1` or a limiter name.
- `bindings` come from `Route::model()` registrations and from model type hints on the controller method, read by reflection. `key` is set only for `{model:field}` routes.
- `where` holds the patterns of the route parameters.

### Routes Snapshot

The snapshot is opt-in and lives outside the routes processors.
`ExtractRoutesAction` serves the stored routes while the manifest is fresh, and otherwise runs the bound `RoutesProcessorContract` and saves a new manifest.
It skips the manifest entirely when `nimbus.snapshot` is `false`.

```mermaid
%%{init: {'theme':'base', 'themeVariables': { 'primaryColor': '#ffffff', 'primaryTextColor': '#18181b', 'primaryBorderColor': '#d4d4d8', 'lineColor': '#71717a', 'secondaryColor': '#f4f4f5', 'tertiaryColor': '#e4e4e7'}}}%%
flowchart TD
    Load[Routes request] --> Read[Read the stored manifest]
    Read --> Config{Config fingerprint matches?}
    Config -->|no| Extract[Extract through the wrapped processor]
    Config -->|yes| Routes{Routes fingerprint matches?}
    Routes -->|no| Extract
    Routes -->|yes| Files{Every file stat matches?}
    Files -->|no| Extract
    Files -->|yes| Serve[Return the stored routes]
    Extract --> Save[Save a new manifest]
    Save --> Return[Return the routes]
```

**Parts:**

- **`ManifestManager`** (`Modules/Routes/Services/Snapshot`) owns the manifest, which is the snapshot of the routes and of everything they depend on. A manifest holds a config fingerprint, a routes fingerprint, the `size` and `mtime` of every tracked file, the creation time, and the extracted routes. The files are the ones an extraction touched, plus `composer.lock` and the OpenAPI files. It also reads, writes and clears manifests, one serialized file per application in `vendor/sunchayn/nimbus/storage`. Writes use a temporary file and a rename, and a missing, corrupt or unwritable file behaves like an empty store.
- **`ClassFileResolved`** (`Modules/Ast/Events`) is the event the AST module dispatches with a file path. `ManifestManager` listens to it, so the AST module never depends on the Routes module.
- **`ResolveClassFileAction`** (`Modules/Ast`) is the single choke point. Every extraction step that needs the file of a class goes through it, and it dispatches `ClassFileResolved`. `LoadClassAstAction` and `ExtractableRouteFactory` use it, so a new extractor needs no extra code.

**How verification stays fast:**

1. `isStale()` checks the cheapest parts first, which are the config fingerprint, then the routes fingerprint, then the files. It returns `true` at the first mismatch.
2. The config and routes fingerprints are `xxh3` hashes of in-memory data.
3. Each file costs one `stat` call and is compared by size and `mtime`. File contents are never read or hashed.
4. A file modified within 2 seconds of the manifest creation time is never trusted, because two edits in the same second can keep the same size and time. An edit right before a save costs at most one extra extraction.
5. A deleted file fails the check.

**Rules:**

- A failed extraction throws before anything is saved.
- The routes are stored with `serialize`. `RulesExtractionError` renders its HTML in the constructor because a `Throwable` cannot be serialized.
- `GET /api/routes?refresh=1` clears the snapshot of the active application before extracting. The response carries `X-Nimbus-Snapshot-At` while the snapshot is enabled.
- `IgnoreRouteErrorAction` and `php artisan nimbus:snapshot:clear` clear all snapshots.
- The ignored routes list is shared by all applications, so adding to it clears every snapshot.

### Schema Building Process

The schema builder converts Laravel validation rules into JSON Schema format with support for nested structures.

```mermaid
%%{init: {'theme':'base', 'themeVariables': { 'primaryColor': '#ffffff', 'primaryTextColor': '#18181b', 'primaryBorderColor': '#d4d4d8', 'lineColor': '#71717a', 'secondaryColor': '#f4f4f5', 'tertiaryColor': '#e4e4e7'}}}%%
flowchart TD
    ValidationRules[Validation Rules] --> SortedRules[Sort by processing order]

    SortedRules --> FieldType

    subgraph FieldLoop["Loop over sorted fields"]
        FieldType{Field is of type:}

        FieldType --> |Root Field| RootProperty[Build Root Property]
        FieldType --> |Dot Notation Field| NestedStructure[Nested Object/Array]
        FieldType --> |Array of Primitives| ArrayProperty[Build Array Items Schema]

        NestedStructure -->|"recurse over segments"| SegmentType

        SegmentType{Segment Type}

        SegmentType -->|Other| IntermediateObjects["Add Object Property <br /><small>(if Missing)</small>"]
        SegmentType -->|`*` segment| ArrayItems[Array Item Creation]
        SegmentType -->|leaf segment| LeafProperty[Build Leaf Property]
    end

    FieldLoop --> FinalSchema[Output Final Schema]

    style ValidationRules fill:#ffffff,stroke:#71717a,stroke-width:2px,color:#18181b
    style FinalSchema fill:#f4f4f5,stroke:#71717a,stroke-width:2px,color:#18181b
    style NestedStructure fill:#e4e4e7,stroke:#71717a,stroke-width:2px,color:#18181b
    style ArrayProperty fill:#e4e4e7,stroke:#71717a,stroke-width:2px,color:#18181b
    style RootProperty fill:#e4e4e7,stroke:#71717a,stroke-width:2px,color:#18181b
```

**Key concepts:**

- **Root fields** - Top-level properties (`name`, `email`).
- **Dot notation** - Nested structures (`user.profile.name`).
- **Array wildcards** - Array items (`items.*.name`).
- **Property building** - Convert validation rules to JSON Schema properties.
- **Recursive processing** - Handle deeply nested structures.

#### Rule Processing

`RuleToSchemaMapper` reads each rule of a field and merges the changes into one property shape. Rule families live in small processors under `Services/RulesMapper/Processors`.

- `ConditionalRuleProcessor` handles `nullable`, `sometimes`, and the `required`, `prohibited`, and `exclude` families.
- `FormatRuleProcessor` handles formats, patterns, `between`, `digits`, `distinct`, and file rules.
- `LookupRuleProcessor` handles `exists` and `unique`.
- `RuleObjectProcessor` handles rule objects such as `RequiredIf`, `ProhibitedIf`, closures, and custom rule classes. It never runs a rule or a condition closure. Only a label and the definition line are kept.
- `Rule::when()` is resolved when its condition is a boolean. A closure condition is ignored.
- `ReadFormRequestHooksAction` reads `prepareForValidation()`, `attributes()`, and `authorize()` from the source. `FormRequestStrategy` uses it to relax merged keys, set the field titles, and add a warning to the root description.
- Rule objects are only seen on the form request path. Inline validation is read from the AST, where a static call such as `Rule::in()` is lost.
- `min`, `max`, `size`, and `between` only store a number. `PropertyBuilder` decides whether it is a length, a value, or an item count from the final type, so the order of the rules does not matter.
- Extra information with no JSON Schema keyword lives in `PropertyAnnotations`. Hints become the `description` of the property. `lookup` and `skipAutofill` are custom keywords read by the client.
- Unknown rules add nothing and never fail the extraction.
- A new rule family needs positive and negative tests, because a wrong mapping creates false validation errors.

#### Query Parameters

`RequestSchemaExtractor` runs `ReadRequestQueryKeysAction` after a strategy matches. It reads literal keys passed to `query`, `input`, `has`, and `only` on a request variable. For `GET` routes, the keys with no rule are added as optional string properties.

### Response Shape Extraction Process

The response shape extraction process resolves the JSON type structure of a route's response. It is triggered asynchronously when the user trigger the response shape download (from the response viewer tab).

#### Shape Extraction Strategies
The system uses the Strategy pattern to inspect the controller and extract the shape using static analysis:

1. **JsonResource Strategy** - Parses the controller return statement to identify Laravel extractable classes (like Spatie Data or JSON Resource).
2. **Raw JSON Response Strategy** - Parses the controller method body to find returned array literals or `response()->json(...)` calls. It infers types from literal values.
3. **Fallback Strategy** - Used if static analysis does not resolve the shape. It parses the actual response JSON body directly and maps types (string, number, boolean, object, array, null) to JSON Schema.

All schema properties built during the response shape extraction process are marked as required by default.

#### Resource Details

- **Pagination** - `PaginatedResourceCollectionStrategy` runs first. It reads `Resource::collection(...)` and `new ResourceCollection(...)` returns whose source calls `paginate`, `simplePaginate`, or `cursorPaginate`, directly or through a variable. It wraps the item schema in the `data`, `links`, and `meta` envelope, with the meta keys of that paginator. Collections that are not paginated keep the single resource shape.
- **Conditional keys** - `InferSchemaFromResourceAstAction` marks a key as optional when its value is `$this->when()`, `whenLoaded()`, `whenNotNull()`, `whenHas()`, `whenCounted()`, or a resource wrapping one of them. Keys inside `mergeWhen()` are optional. Keys inside `merge()` are kept as they are. The type comes from the value given to the helper when there is one.

### Request Flow

How user interactions translate to API calls through the relay system.

```mermaid
%%{init: {'theme':'base', 'themeVariables': { 'primaryColor': '#ffffff', 'primaryTextColor': '#18181b', 'primaryBorderColor': '#d4d4d8', 'lineColor': '#71717a', 'secondaryColor': '#f4f4f5', 'tertiaryColor': '#e4e4e7'}}}%%
sequenceDiagram
    participant User
    participant VueFrontend as Vue Frontend
    participant LaravelBackend as Laravel Backend
    participant APIEndpoint as API Endpoint

    critical Initialization
        LaravelBackend->>VueFrontend: Populate Routes with Schemas
    end
    
    User->>VueFrontend: Select Route
    VueFrontend->>User: Display Route on UI
    
    User->>VueFrontend: Configure Request
    User->>VueFrontend: Trigger Request
    VueFrontend->>VueFrontend: Prepare request for relaying
    VueFrontend->>LaravelBackend: Send Request to Relay Endpoint
    LaravelBackend->>APIEndpoint: Relay HTTP Request
    APIEndpoint->>LaravelBackend: Return Response
    LaravelBackend->>LaravelBackend: Prepare endpoint response into relay response
    LaravelBackend->>VueFrontend: Return relayed response
    VueFrontend->>User: Display Response
```

**Sign URL.** When the request option is on for a route with the `signed` middleware, the frontend first calls `POST /api/magic/signed-url` with the full URL. `SignRouteUrlAction` matches the route without running it, refuses routes that lack the `signed` middleware or a name, and returns the URL signed for the host of the given URL, because the signature covers the host. The frontend relays a copy of the request that targets the signed URL, so the tab keeps its own endpoint.

**Lookup values.** When a request becomes active, `useLookupValuesStore` collects the `lookup` annotations of its schema and posts them to `/api/magic/lookup-values` in one call.
`ReadLookupValuesAction` reads at most 20 values per pair, and only for pairs that the route's own extracted schema declares.
The lists stay in memory, autofill picks from them at random, and the store reloads them on an environment change and after a write request.

**Token for user.** `TokenForUserAuthorizationHandler` creates the token through the user model's `createToken` and reads both the Sanctum and the Passport result without referencing their classes. It implements `RevokesAfterResponse`, and `RequestRelayAction` calls `revoke()` in a `finally` block after sending.

**Transaction mode.** When the relayed request carries `X-Nimbus-Transaction-Mode`, `TransactionModeListener` (Magic module) runs on `RouteMatched`. It opens a transaction on every connection in `database.connections` and rolls each back in reverse order on terminate. Connections that fail to connect are skipped, logged at debug level, and listed in the `X-Nimbus-Transaction-Skipped` response header.

**Actor header.** The default special authentication injector, `ActorHeaderInjector`, adds `X-Nimbus-Actor` as `guard:key` to the relayed request. In the target application, `ActorHeaderListener` (Magic module) runs on `RouteMatched`, which fires before route middleware. It loads the user with the guard's provider and `retrieveById`, then calls `Auth::shouldUse()` and `setUser()`. The header is unsigned and trusted whenever Nimbus is active, so `allowed_envs` is the only gate. `NimbusHeadersData` reads and validates the Nimbus headers in one place.

**User picker.** The picker calls `GET /nimbus/api/actors?guard=&q=`. `ListActorsAction` (Magic module) reads the guard's Eloquent provider and returns at most 20 `ActorData` entries with the guards list. The chosen guard travels as `authorization.guard` in the relay payload and `ActorHeaderInjector::forGuard()` puts it in the actor header.

**Time travel.** The frontend sends `X-Nimbus-Time-Travel` to the relay, and the relay forwards it to the target request. `TimeTravelListener` (Magic module) parses it on `RouteMatched`, calls `setTestNow()` on `Carbon` and `CarbonImmutable`, and restores both on terminate.

**Insight collection.** Insight shows what Laravel did while it handled a relayed request.

1. For a current host request, `RequestRelayAction` adds an `X-Nimbus-Insight` header with a new UUID.
2. In the target request, `InsightCollectorListener` starts `InsightsService` on `RouteMatched`, but only for a valid id.
3. `InsightsService` runs the collectors (queries, logs, exceptions, gates, cache, jobs, mail, notifications, HTTP calls, and events). Each collector returns a typed result that extends `InsightCollectorResult`. Queries and HTTP calls also report `offset_ms`, measured from the start of the request with `InsightClock`.
4. The results fill `InsightData`. Its `toArray()` builds the shape sent to the frontend.
5. On `RequestHandled`, `InsightStore` writes one JSON file under `vendor/sunchayn/nimbus/storage/insight`. This runs before the response is sent.
6. `PullInsightAction` reads and deletes the file. The relay returns it as `insight`, or null when there is no file. Files that are never read are removed after ten minutes.

Limits are 500 queries, 200 entries for every other list, and 1 MB. Excess is counted in `dropped`.
`SecretBindingMasker` hides bindings of columns named like `password`, `token`, or `secret`. It runs only in production.

The frontend types come from `InsightIntellisense`, which reads the `@phpstan-type` aliases of the result classes and the return type of `InsightData::toArray()`.
After a change there, run `php bin/intellisense`. CI fails a PR when a generated file is stale.

#### Workspace Flow

When the workspace is on, saving and opening requests use the `nimbus/api/workspace` routes. The disk is the source of truth for what exists. `nimbus.json` only stores the order.

**Reading**

`ScanWorkspaceAction` walks the disk once and returns a `WorkspaceScanResult`. Every read comes from it. It never follows links, and it reconciles each folder with the saved order. If the result differs from `nimbus.json`, it saves the manifest. It uses `TryLockWorkspaceAction` for that save, so a busy lock or a failed write never fails a read.

**Writing**

`SaveRequestFileAction` is the only write path for a request, so save and move share it. Every mutation follows the same order.

1. Take the lock with `LockWorkspaceAction`. It waits for other processes and can be entered again by the same process.
2. Scan once with `ScanWorkspaceAction`. A request that waited for the lock sees what the earlier request wrote, so it never works on stale state.
3. Check the hash. A mismatch returns 409.
4. Change the disk. Files are written to a temporary file and renamed, and folders are never deleted through a link.
5. Edit the manifest from that scan and save it. There is no second scan. An action never rebuilds the manifest by hand. It calls a method of `ManifestFile` that returns a changed copy, and writes the copy with `WriteWorkspaceFileData::fromManifest()`.
6. Release the lock.

The lock is an exclusive `flock` on a file in the system temp directory, one per workspace. It stays out of the repository. A nested call in the same process passes straight through, so an action can call another action that locks. `TryLockWorkspaceAction` never waits and returns false when another process holds the lock.

**Manifest**

`nimbus.json` is a `ManifestFile` with two flat maps. `folders` maps a parent path to the ordered names of its folders, and the empty path is the root. `requests` maps a folder path to the ordered request ids.

```json
{
  "folders": { "": ["users", "billing"], "users": ["admin"] },
  "requests": { "": ["id-1"], "users": ["id-3", "id-2"] }
}
```

The scan reconciles each folder with the disk using three rules.

- Entries the manifest lists keep their place.
- Entries it does not list go to the end by name.
- Entries that are gone from the disk are dropped.

Reordering replaces one key. Renaming a folder rewrites the keys under it and its name in its parent list, so it keeps its place. The folder of a request is the directory of its file, whatever the file says.

`ManifestFile` is immutable. These methods return a new copy.

| Method | Effect |
| --- | --- |
| `addFolder()` / `removeFolder()` | Add a folder and the folders above it at the end, or remove a folder with everything inside it |
| `withFolderRenamed()` | Rename a folder in place and rewrite the keys under it |
| `addRequest()` / `removeRequest()` | Add a request at the end of its folder, or remove it from its folder |
| `entryIdentities()` | List the identities of the folders and requests it holds, in the saved order |

`ManifestFile::fromEntries()` builds the manifest from entries that are already in the order to save, which is how the reorder actions write it.

**Routes**

The routes live in `routes/api.php` under the `workspace` prefix. A request id must match `[A-Za-z0-9_-]{8,64}`, which keeps `order` from being read as an id.

| Route | Action |
| --- | --- |
| `GET /workspace` | List the folders and request summaries in order |
| `GET /workspace/requests/{id}` | Read one request |
| `PUT /workspace/requests/{id}` | Save a request with its last known hash |
| `PUT /workspace/requests/{id}/location` | Move or rename a request with its last known hash |
| `DELETE /workspace/requests/{id}` | Delete a request |
| `PUT /workspace/requests/order` | Save the order of the requests in one folder |
| `POST /workspace/folders` | Create a folder |
| `PATCH /workspace/folders` | Rename a folder without moving it |
| `DELETE /workspace/folders` | Delete a folder and its requests |
| `PUT /workspace/folders/order` | Save the folder order from a list of folder paths |

```mermaid
sequenceDiagram
    participant VueFrontend as Vue Frontend
    participant LaravelBackend as Laravel Backend
    participant Disk as .nimbus folder

    VueFrontend->>LaravelBackend: PUT /workspace/requests/{id} with the last known hash
    LaravelBackend->>LaravelBackend: Validate the shape, take the lock
    LaravelBackend->>Disk: Scan once and compare the hash
    LaravelBackend->>Disk: Write a temporary file, rename it, save nimbus.json
    LaravelBackend->>VueFrontend: Return the request and the new hash
    VueFrontend->>LaravelBackend: GET /workspace and GET /workspace/requests/{id}
    LaravelBackend->>Disk: Scan, and save nimbus.json if it drifted
    LaravelBackend->>VueFrontend: Return summaries or one request
```

---

## Design Principles

### Single Responsibility Principle

Each class has one clear purpose and reason to change.

**Examples:**

- `RouteExtractorService` - Orchestrates route extraction.
- `SchemaBuilder` - Converts validation rules to schemas.
- `RequestRelayAction` - Handles HTTP request forwarding.
- `PropertyBuilder` - Builds individual schema properties.

### Dependency Injection

Services are injected rather than instantiated directly.

```php
class RouteExtractorService
{
    public function __construct(
        protected SchemaExtractor $schemaExtractor,
        protected ExtractableRouteFactory $routeFactory,
        protected IgnoredRoutesService $ignoredRoutesService,
    ) {}
}
```

### Immutable Value Objects

Data structures don't change after creation, ensuring predictable behavior.

```php
readonly class ExtractedRoute
{
    public function __construct(
        public readonly Endpoint $uri,
        public readonly array $methods,
        public readonly Schema $schema,
    ) {}
}
```

### Strategy Pattern

Different algorithms encapsulated in separate classes for flexibility.

**Examples:**

- `FormRequestExtractorStrategy` - Extracts rules from Form Request classes.
- `InlineRequestValidatorExtractorStrategy` - Extracts inline validation.
- `BearerAuthorizationHandler` - Handles Bearer token auth.
- `CurrentUserAuthorizationHandler` - Handles session-based auth.

### Actions vs Services

The codebase distinguishes between **Actions** and **Services** based on their responsibilities.

#### Actions

**Definition:** A single, composable unit of work that performs one discrete operation.

**Characteristics:**
- Single responsibility - performs one complete operation.
- Composable - can be called by other actions, services, or controllers.
- Stateless - only holds dependencies, no internal mutable state.
- Returns results - produces DTOs, value objects, or collections.
- Plain inputs - takes a few typed parameters, one per value, and the controller reads them from the request. A DTO is only for many fields, an input that several callers build, or an input that needs resolving.
- Workflow-oriented - may orchestrate multiple steps internally.

**Example:**
```php
class RequestRelayAction
{
    public function execute(RelayRequest $request): RelayResponse
    {
        // Performs one complete workflow: relay HTTP request
    }
}
```

#### Services

**Definition:** A reusable helper that encapsulates domain-specific logic or manages data.

**Characteristics:**
- Reusable logic - provides methods used by multiple actions or controllers.
- May hold state - if part of its responsibility.
- Non-orchestrating - it does not perform complete workflows.
- Domain/infrastructure focused - manages persistence, caching, configuration.

**Example:**
```php
class IgnoredRoutesService
{
    public function isIgnored(string $routeName): bool
    {
        // Provides reusable logic for route filtering
    }
}
```

#### Quick Comparison

| Feature | Action | Service                                 |
|---------|--------|-----------------------------------------|
| **Purpose** | Single unit of work / workflow | Reusable domain or infrastructure logic |
| **State** | Stateless beyond dependencies | Can hold state if necessary             |
| **Return** | Value, DTO, collection | Self, Side-effect, or data              |
| **Orchestration** | Can orchestrate multiple steps | Does not orchestrate                    |
| **Composable** | Yes | Usually used by actions or controllers  |

**Rule of Thumb:** If the class performs one discrete operation and returns a result, it's an **Action**. If the class provides reusable logic or manages state, it's a **Service**.

---

## Development Environment Setup

### Local Development Setup

#### 1. Clone the Package Repository

```bash
git clone https://github.com/sunchayn/nimbus.git
cd nimbus
composer install
npm install
```

#### 2. Run the Workbench

The `workbench/` directory is a Laravel app powered by [Orchestra Testbench](https://packages.tools/testbench). It loads the package with demo routes, an OpenAPI file, and seeders, so no host application is needed.

```bash
composer serve
```

This builds the workbench (assets, SQLite database, migrations) and starts two servers with `npx concurrently`. Press Ctrl+C to stop both.

| Server | URL | Role |
|--------|-----|------|
| Main | `http://127.0.0.1:8000` | Serves the app. Nimbus is available at `/demo`. |
| Relay | `http://127.0.0.1:8001` | Receives the requests Nimbus relays. |

#### 3. Why Two Servers

The built-in PHP server handles one request at a time. When the relay endpoint calls back into the application, a single server would wait for itself and deadlock. `composer serve` sets `APP_URL` and `NIMBUS_RELAY_ENDPOINT` as environment variables so the main server relays through the second one.

#### 4. Run Frontend Development Server

```bash
# Inside nimbus directory
npm run dev
```

To run the two servers and Vite together in one terminal, use `composer dev`. It runs `composer serve` and `npm run dev` side by side through `npx concurrently`, and Ctrl+C stops everything.

#### 5. Access Nimbus

Open the Nimbus endpoint of the workbench:

```
http://127.0.0.1:8000/demo
```

#### 6. Run Nimbus Commands

To try the package Artisan commands against the workbench, use the `nimbus` Composer script. It forwards the arguments to Testbench.

```bash
composer nimbus nimbus:doctor
```

### Testing Different Laravel Versions

Use Composer scripts to switch between Laravel versions:

```bash
# Switch to Laravel 10
composer run switch:l10

# Switch to Laravel 11
composer run switch:l11

# Switch to Laravel 12
composer run switch:l12
```

These scripts update `orchestra/testbench` and all related dependencies automatically.

After switching, run tests to verify compatibility:

```bash
composer test:parallel
```

---

## Development Workflow

### Code Organization

Follow the established module structure when adding new functionality.

**Backend modules:**

```
src/Modules/
├── Config/         # Add new configuration enums here
├── Routes/         # Route extraction and normalization logic
├── Schemas/        # Schema generation and transformation
└── Relay/          # HTTP relay and authorization handlers
```

**Frontend structure:**

```
resources/js/
├── components/
│   ├── base/       # Reusable UI components (buttons, inputs)
│   ├── common/     # Shared components (modals, notifications)
│   ├── domain/     # Business logic components (request builder)
│   └── layout/     # Layout components (panels, sidebar)
├── composables/    # Reactive stateful logic
├── stores/         # Global state management (Pinia)
└── utils/          # Pure utility functions
```

### Git Workflow

#### 1. Fork and Clone

```bash
git clone https://github.com/YOUR_USERNAME/nimbus.git
cd nimbus
git remote add upstream https://github.com/sunchayn/nimbus.git
```

#### 2. Create Feature Branch

```bash
git checkout -b feature/your-feature-name origin/base
```

Use descriptive branch names:
- `feature/add-openapi-support`
- `fix/schema-generation-nested-arrays`
- `refactor/extract-property-builder`

#### 3. Make Changes

- Follow coding standards (see [Coding Standards](#coding-standards)).
- Write tests for new functionality.
- Update documentation if needed.
- Keep commits focused and atomic.

#### 4. Test Your Changes

```bash
# Backend tests
composer test

# Frontend tests
npm run test:run

# Linting
composer style:fix
npm run style:fix
```

#### 5. Commit Changes

Use conventional commit messages:

```bash
git add .
git commit -m "feat(schemas): add support for nested array validation"
```

**Commit format:** `type(scope): description`

**Types:**
- `feat` - New feature.
- `fix` - Bug fix.
- `refactor` - Code restructuring.
- `docs` - Documentation changes.
- `test` - Adding tests.
- `chore` - Maintenance tasks.
- `build` - Dependencies or CI changes.

#### 5. Push and Create Pull Request

```bash
git push -u origin feature/your-feature-name
```

Then create a pull request on GitHub with:
- Clear description of changes.
- Reference to related issues.
- Screenshots for UI changes.
- Testing instructions.

---

## Testing Strategy

### Backend Testing

**Test organization:**
- Tests mirror the module structure.
- Each service has corresponding test classes.
- Integration tests verify end-to-end functionality.
- Unit tests focus on individual methods.

**Testing principles:**
- Test behavior, not implementation.
- Mock external dependencies.
- Use descriptive test names.
- Keep tests focused and independent.

**Running tests:**

```bash
# Run all tests
composer test

# Run tests in parallel (faster)
composer test:parallel

# Run with coverage
composer test:coverage

# Run specific test class
composer test -- --filter SchemaBuilderTest

# Run specific test method
composer test -- --filter testBuildsSchemaFromValidationRules
```

**Test example:**

```php
class SchemaBuilderUnitTest extends TestCase
{
    public function test_it_builds_schema_for_simple_validation_rules(): void
    {
        // Arrange
        
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'age' => ['integer', 'min:18'],
        ];

        // Act
        
        $schema = $this->schemaBuilder->build($rules);

        // Assert
        
        $this->assertArrayHasKey('name', $schema['properties']);
        $this->assertEquals('string', $schema['properties']['name']['type']);
        $this->assertTrue($schema['properties']['name']['required']);
    }
}
```

### Frontend Testing

**Component testing guidelines:**
- Test user interactions and outcomes.
- Mock external dependencies (API calls, stores).
- Use `data-testid` attributes for selectors.
- Focus on component behavior, not implementation details.
- Never assert Tailwind class names.
- Nuxt UI is installed globally in `resources/js/tests/setup.ts`, so `mount` works for base components without extra setup.
- Overlays such as dialogs, popovers and menus render in `document.body`, so assert on `document.body` or `screen`.

**Linting and formatting:**

```bash
# Check styling issues
npm run style:check

# Automatically fix styling issues
npm run style:fix
```

**Running component tests:**

```bash
# Run all tests
npm run test:run

# Run tests in watch mode
npm run test

# Run specific test file
npm run test:run -- RequestBuilder.test.ts
```

**Test example:**

```typescript
import { mount } from '@vue/test-utils'
import { describe, it, expect } from 'vitest'
import RequestBuilder from '@/components/domain/RequestBuilder.vue'

describe('RequestBuilder', () => {
  it('validates required fields', async () => {
    const wrapper = mount(RequestBuilder, {
      props: {
        schema: {
          properties: {
            name: { type: 'string', required: true }
          }
        }
      }
    })

    // Trigger validation
    await wrapper.find('[data-testid="submit-btn"]').trigger('click')

    // Assert error message appears
    expect(wrapper.find('[data-testid="error-message"]').text())
      .toContain('name is required')
  })
})
```

---

## Contributing Process

### Before You Start

1. **Check existing issues** - Someone may already be working on it.
2. **Open an issue first** - For major changes, discuss the approach.
3. **Read the documentation** - Understand the architecture and patterns.
4. **Set up your environment** - Follow the setup guide above.

### Development Process

Follow the [Git Workflow](#git-workflow) guide.

#### Update Documentation

If your changes affect:
- **User-facing features** → Update User Guide
- **Architecture or patterns** → Update Contributor Guide
- **Configuration** → Update config comments and README

#### Submit Pull Request

**PR title format:** `type(scope): brief description`

**PR description should include:**
- What changes were made.
- Why the changes were necessary.
- How to test the changes.
- Screenshots for UI changes.
- Related issues (e.g., "Closes #123").

**Example PR description:**

```markdown
## Description
Adds support for extracting validation rules from custom validation rule objects.

## Motivation
Currently, Nimbus only supports array-based validation rules. Many Laravel apps use custom rule objects, which are not extracted.

## Changes
- Added `RuleObjectExtractor` to handle custom rule objects
- Updated `SchemaExtractor` to detect and use the new extractor
- Added tests for rule object extraction

## Testing
1. Create a route with custom rule object validation
2. Access Nimbus interface
3. Verify the route appears with correct schema

Closes #42
```

### Pull Request Guidelines

#### Code Review Checklist

Before submitting, verify:

- [ ] Code follows established patterns and conventions.
- [ ] All tests pass.
- [ ] New functionality has test coverage.
- [ ] Documentation is updated.
- [ ] No linting or formatting errors.
- [ ] Commits are clean and well-described.
- [ ] PR description is clear and complete.

#### What Reviewers Look For

**Code quality:**
- Follows SOLID principles.
- Appropriate use of Actions vs Services.
- Proper dependency injection.
- Clear, descriptive naming.

**Testing:**
- Adequate test coverage.
- Tests focus on behavior, not implementation.
- Edge cases are considered.
- Tests are independent and repeatable.

**Documentation:**
- Code is self-documenting where possible.
- Complex logic has explanatory comments.
- User-facing changes documented in User Guide.
- Architecture changes documented in Contributor Guide.

**Performance:**
- No obvious performance issues.
- Efficient algorithms and data structures.
- Appropriate use of caching.

**Breaking changes:**
- Clearly documented.
- Migration path provided if applicable.
- Version bump follows semantic versioning.

---

## Coding Standards

### PHP Coding Standards

#### Method Naming

Use action-oriented, domain-specific names that clearly communicate intent.

**Good examples:**

```php
// Action-oriented + domain-specific
public function switchToRouteDefinitionOf(string $method): void
public function initializeRequest(Route $route, array $availableRoutes): void
public function executeCurrentRequest(): void
public function validateUserPreferences(array $data): bool
public function generateCurlCommand(Request $request): string
```

**Poor examples:**

```php
// Implementation-focused, unclear intent
public function updateSchemaAndPayloadForMethod(string $method): void
public function setupRequestData(Route $route, array $routes): void
public function processRequest(): void
public function doValidation(array $data): bool
```

#### Type Declarations

Always use type declarations for parameters and return types.

```php
// Good
public function buildSchema(array $rules): array
{
    // Implementation
}

// Bad
public function buildSchema($rules)
{
    // Implementation
}
```

#### Readonly Properties

Use readonly properties for immutable data.

```php
readonly class ExtractedRoute
{
    public function __construct(
        public readonly Endpoint $uri,
        public readonly array $methods,
        public readonly Schema $schema,
    ) {}
}
```

### Vue.js Coding Standards

#### Composition API

Always use `<script setup>` with TypeScript.

```vue
<script setup lang="ts">
import { ref, computed } from 'vue'

// Props
const props = defineProps<{
  title: string
  items: Item[]
}>()

// Emits
const emit = defineEmits<{
  update: [value: string]
}>()

// State
const isLoading = ref(false)

// Computed
const filteredItems = computed(() => {
  return props.items.filter(item => item.active)
})

// Methods
const handleUpdate = (value: string) => {
  emit('update', value)
}
</script>

<template>
  <!-- Template content -->
</template>
```

#### Component Structure Order

Organize component code in this order:

1. Imports.
2. Props and emits.
3. Reactive state (ref, reactive).
4. Computed properties.
5. Methods/functions.
6. Lifecycle hooks.
7. Watch statements.

#### TypeScript Usage

- Use strict type checking.
- Define interfaces for complex objects.
- Avoid `any` type.
- Use type assertions sparingly.

```typescript
// Good - explicit types
interface RequestConfig {
  method: string
  url: string
  headers: Record<string, string>
  body?: unknown
}

const config: RequestConfig = {
  method: 'POST',
  url: '/api/users',
  headers: { 'Content-Type': 'application/json' }
}

// Bad - any type
const config: any = { /* ... */ }
```

---

## Style Guides

### Comment Style Guide

#### Docblock Format

Use docblocks to explain purpose and business context, not implementation.

```php
/**
 * Builds a JSON Schema from Laravel validation rules.
 *
 * This method handles nested structures using dot notation and array wildcards.
 * It processes fields in a specific order to ensure parent objects exist before
 * child properties are added.
 * 
 * @param array<string, array<int, string|object>> $rules Laravel validation rules
 * @return array<string, mixed> JSON Schema representation
 */
public function build(array $rules): array
{
    // Implementation
}
```

#### Inline Comments

Explain **why** decisions were made, not **what** the code does.

```php
// Good - explains reasoning
// Process parent fields first to ensure nested objects exist
$sortedFields = $this->sortFieldsByDepth($fields);

// Bad - restates the obvious
// Loop through the fields
foreach ($fields as $field) {
    // ...
}
```

#### TODO Comments

Use categorized TODO comments for future work.

```php
// TODO [Feature]: Add support for custom validation rule objects
// TODO [Enhancement]: Cache compiled schemas for better performance
// TODO [Bug]: Fix handling of conditional validation rules
// TODO [Refactor]: Extract cookie decryption into dedicated service
// TODO [Performance]: Optimize schema generation for large rule sets
// TODO [Documentation]: Add examples for complex nested structures
// TODO [Test]: Add integration tests for authentication flow
```

**Allowed categories:**

| Category | Purpose | Example |
|----------|---------|---------|
| **Feature** | New functionality planned | Investigate supporting Closures for route extraction |
| **Enhancement** | Improvement to existing functionality | Convert logged-in user to bearer token |
| **Bug** | Known defect that needs fixing | Implement impersonation logic properly |
| **Refactor** | Code reorganization needed | Extract cookie creation into service |
| **Performance** | Optimization opportunity | Cache authorization handlers |
| **Documentation** | Missing or incomplete docs | Add examples for custom auth strategies |
| **Test** | Missing or incomplete test coverage | Add integration tests for relay flow |

### Tailwind CSS Usage

#### Use Semantic and Token Utilities

Use Tailwind utility classes built from the design system. Avoid custom CSS when possible.

```vue
<!-- Good - semantic and token utilities -->
<div class="flex h-screen max-h-screen overflow-hidden">
  <div class="bg-muted border-r border-default p-4">
    <h2 class="text-lg font-semibold text-highlighted mb-4">Routes</h2>
  </div>
</div>

<!-- Bad - raw palette classes and arbitrary values -->
<div class="bg-white border-r border-zinc-200 p-[14px] z-[50]">
  <h2 class="text-zinc-900">Routes</h2>
</div>
```

Semantic utilities follow dark mode, so a `dark:` twin is not needed.

#### Component Class Extraction

For repeated patterns, extract to component props or composables, not CSS classes.
Component sizes and colors belong to the theme preset, not to the call site.

---

## Design System

Nimbus uses Nuxt UI v4 behind thin `App*` wrappers.

### Structure

1. `resources/css/themes/base.css` holds the default theme. The tokens that do not change between modes sit in one `@theme static` block. The colors, shadows and motion sit on `:root`, with a `.dark` block for the values that differ in dark mode. The layout sizes, such as the toolbar height and the sidebar width, are in the `@theme static` block too.
2. `tools/ui/theme.js` holds the Nuxt UI component preset. It has shared class strings at the top and one section per component in alphabetical order. It is passed to the Nuxt UI plugin in `vite.config.js`.
3. `resources/js/components/base` holds the wrappers. A wrapper keeps the `App` name, exposes the Nuxt UI props, and passes attributes through. It holds no sizes, colors or classes.

Only files in `components/base` import from `@nuxt/ui`. The exceptions are `app.ts`, `App.vue`, the test setup and the Vite config.

### Token Layers

1. Utility tokens sit in the `@theme static` block. Each one has a single name, the one its utility uses, such as `--spacing-card` for `p-card`. A theme overrides that name directly. This covers the spacing scale and roles, icon and row sizes, widths, control text, border width, layers and the disabled opacity.
2. Primitives and semantic tokens stay as runtime variables when they change between modes or feed a lookup. These are the `--ui-*` colors, the surface colors, `--elevation-*`, the durations, and the control scale (`--control-h-*`, `--control-px-*`, `--control-gap-*`). Components read these through an alias in the `@theme inline` block.
3. Component tokens are narrow knobs, such as `--tab-active-bg`, `--tab-active-shadow`, `--tab-active-border`, `--sidebar-item-active-bg` and `--overlay-separator`. Each one defaults to a semantic token.

A theme can override any layer. Most themes only touch primitives and semantic tokens.
Component tokens let a theme change one component without touching the others.

### The Preset Never Changes Per Theme

1. `tools/ui/theme.js` holds no theme name, no raw palette class, and no arbitrary px, rem or hex value.
2. Every visual difference between themes is a token. If a difference cannot be expressed with an existing token, add a token to `base.css` with the current value first, then read it in the preset.
3. Run `npm run check:theme` after you edit the preset. It fails on a raw palette class, a theme name, a variable class such as `p-(--spacing-card)`, an arbitrary value, a `calc()` or `var()` inside an arbitrary class, numeric spacing with a role such as `gap-2`, or a numeric `duration-*` or `ring-*`. It also scans `app.css` and `vendor.css` for raw px and rem values.

### Token Utilities

Classes never read a token with the variable syntax, such as `gap-(--spacing-base)`, and never put a `calc()` in a class such as `h-[calc(var(--toolbar-height)+2*var(--spacing-line))]`.
Each token has a named utility instead, and a `calc()` goes inside the token, such as `--spacing-pane-header`.
Most tokens are registered in the `@theme static` block of `base.css`, so Tailwind builds the utilities from its namespaces.
The colors, shadows and motion are registered in the `@theme inline` block and read a runtime variable.
The control scale and the toolbar heights have no Tailwind namespace for their utilities, so `app.css` defines them with `@utility`.
Every utility reads a variable, so a theme that overrides the variable also changes the utility.
Plain CSS reads the same names, such as `var(--spacing-line)` and `var(--text-xs)`.

| Family | Utilities | Token |
| --- | --- | --- |
| Gaps and spacing | `gap-tight`, `gap-base`, `gap-loose`, also with `p`, `m` and the other spacing prefixes | `--spacing-tight`, `--spacing-base`, `--spacing-loose` |
| Surface padding | `p-card`, `p-dialog`, `p-popover`, `p-menu`, `p-toast`, `p-panel`, `p-tabs` | `--spacing-card` and the matching `--spacing-*` |
| Role gaps | `gap-dialog-gap`, `gap-tabs-gap`, `gap-nav-gap` | `--spacing-dialog-gap`, `--spacing-tabs-gap`, `--spacing-nav-gap` |
| Pane | `gap-pane`, `gap-group`, `h-pane-header`, `size-pane-header`, `rounded-pane`, `-ms-bleed`, `w-bleed` | `--spacing-pane`, `--spacing-group`, `--spacing-pane-header`, `--radius-pane`, `--spacing-bleed` |
| Small boxes | `size-dot-xs`, `size-dot-sm`, `size-dot-md`, `h-chip-sm`, `min-w-chip-sm`, `after:w-hit-sm`, `after:w-hit-lg` | `--spacing-dot-*`, `--spacing-chip-sm`, `--spacing-hit-*` |
| Control height | `h-control-*`, `min-h-control-*`, `w-control-*`, `min-w-control-*` | `--control-h-*` |
| Control padding | `px-control-*`, `ps-control-*`, `pe-control-*` | `--control-px-*` |
| Control gap | `gap-control-*` | `--control-gap-*` |
| Control text | `text-control-*`, which also sets the line height | `--text-control-*` |
| Icons and rows | `size-icon-*`, `size-nav-icon`, `h-item-sm`, `h-item-md` | `--spacing-icon-*`, `--spacing-nav-icon`, `--spacing-item-*` |
| Text | `text-xxs`, `text-menu-label`, `leading-compact` | `--text-xxs`, `--text-menu-label`, `--leading-compact` |
| Border width | `ring-line`, `border-b-line`, `border-s-line`, `border-e-line`, `w-line`, `h-line` | `--spacing-line`, `--ring-width-line` |
| Focus ring | `ring-focus` | `--ring-width-focus` |
| Elevation | `shadow-control`, `shadow-overlay`, `shadow-modal`, `shadow-tab-active` | `--elevation-*`, `--tab-active-shadow` |
| Layers | `z-sticky`, `z-raised`, `z-overlay`, `z-toast` | `--z-index-*` |
| Motion | `duration-fast`, `duration-base`, `duration-slow`, `animate-fade-in-fast`, `animate-fade-out-base`, `animate-collapsible-down` | `--duration-*`, `--ease-emphasized` |
| States | `opacity-disabled`, `translate-y-press`, `translate-y-tooltip-nudge` | `--opacity-disabled`, `--spacing-press`, `--spacing-tooltip-nudge` |
| Overlay sizes | `min-w-overlay`, `max-w-popover`, `max-w-dialog`, `max-w-dialog-lg`, `max-w-tab`, `max-h-dialog` | `--min-width-overlay`, `--max-width-popover`, `--max-width-dialog`, `--max-width-dialog-lg`, `--max-width-tab`, `--max-height-dialog` |
| Component colors | `bg-separator`, `bg-tab-active-bg`, `text-tab-active-text`, `ring-tab-active-border`, `bg-sidebar-item-active`, `caret-default` | the matching component token |
| Layout | `h-toolbar`, `min-h-toolbar`, `h-sub-toolbar`, `min-h-sub-toolbar` | `--toolbar-height`, `--sub-toolbar-height`, also `--sidebar-expanded-width` and `--sidebar-collapsed-width` |

The control sizes are `xs`, `sm`, `md` and `lg`.
To add a utility, register the token in `base.css` or `app.css`.
`createTwMergeConfig` in `tools/ui/theme.js` reads the token names from `base.css`, so nothing is listed twice.
Tailwind merge needs the names to replace a Nuxt UI default class, such as `shadow-overlay` over `shadow-lg`.
Only the control sizes are added by hand, because they come from `@utility` rules.
Variables that Reka sets, such as `--reka-select-trigger-width`, keep the variable syntax.

### Adding a Theme

1. Create `resources/css/themes/<name>.css`.
2. Put the overrides in one `[data-theme='<name>']` block, and the dark values in a `.dark[data-theme='<name>']` block.
3. The file holds only variable overrides. It has no component selectors and no `@apply`.
4. A theme that needs its own font loads it in the same file, so other themes do not pay for it.
5. The app ships only the default theme today. When a second theme exists, its file is loaded on demand and `data-theme` is set next to the `.dark` class.

### Control Scale

| Size | Control height | Item row |
| --- | --- | --- |
| `xs` | 20px | |
| `sm` | 24px | 24px with `text-xs` |
| `md` | 28px, the default | 28px with `text-sm` |
| `lg` | 32px | |

Use the component `size` prop. For custom elements use `h-control-md`, `px-control-md`, `gap-control-md` and `size-icon-md`.
Radius roles are `rounded-sm` for items, buttons and tooltips, `rounded-md` for inputs, cards and menus, and `rounded-lg` for dialogs and the command popover.
Overlays fade only, with no zoom or slide.

### Spacing Scale

Every padding and gap in the preset comes from one scale of tokens in `resources/css/themes/base.css`.
Wrappers and call sites never pick their own value.

| Token | Value | Used for |
| --- | --- | --- |
| `--spacing-tight` | 4px | Gaps inside rows, label to field, title to description |
| `--spacing-base` | 8px | Gaps between controls, dialog footer buttons, panel padding |
| `--spacing-loose` | 12px | Gaps between groups of content |
| `--spacing-menu` | 4px | Inset of dropdown, select and command groups, and their separators |
| `--spacing-popover` | 8px | Popover content |
| `--spacing-card` | 12px | Cards and panels inside pages |
| `--spacing-toast` | 12px | Toasts |
| `--spacing-dialog` | 12px | Modal and slideover surface |
| `--spacing-dialog-gap` | 12px | Space between the dialog header, body and footer |
| `--max-width-dialog` | 480px | Default dialog width |
| `--max-width-dialog-lg` | 560px | Dialogs that show a code block, set with `max-w-dialog-lg` on the content slot |
| `--max-height-dialog` | 70dvh | Dialog height limit, the body scrolls inside it |

The control scale (`--control-px-*` and `--control-gap-*`) sets the inside of buttons, fields, tabs and menu rows.
Dialogs pad the surface once and use no dividers, so the header, body and footer slots add no padding.
Content passed into a popover or dialog slot adds no outer padding, because the surface already has it.
Dialog titles are `text-sm` semibold with a `size-icon-md` icon, and descriptions are `text-xs` muted, 4px below the title.
The close button is `sm` and sits in the title row.
Dialog footer buttons use `size="sm"`, and code boxes inside a dialog use `text-xs` mono with `p-base` and scroll inside the body.
Alerts pad 8px by 10px with `text-xs` text and a `size-icon-sm` icon.
Group labels in menus and selects use 11px semibold muted text, with no uppercase, and a line above every group after the first.

### Adding a Wrapper

1. Create `resources/js/components/base/<name>/App<Name>.vue` that wraps the Nuxt UI component, imported explicitly, for example `import UButton from '@nuxt/ui/components/Button.vue'`.
2. Expose the Nuxt UI props and slots and pass `data-testid` through.
3. Export it from the folder `index.ts`.
4. Add the visual rules to the component section in `tools/ui/theme.js`, in alphabetical order.
5. Add a test in `resources/js/tests/components/base` that checks behavior.

### Changing a Theme Value

1. Change colors, scale values, elevation, layers and durations in `resources/css/themes/base.css`.
2. Change how a component uses them in its section of `tools/ui/theme.js`, then run `npm run check:theme`.
3. Check the result in the running app, in light and dark mode.

### Icons

1. Icons come from the HugeIcons collection. Write full literal names such as `i-hugeicons-cancel-01`.
2. Use them through `AppIcon` or an `icon`, `leading-icon` or `trailing-icon` prop.
3. Never build a name from parts, because a name built at runtime is not bundled and would fetch from the network.
4. When data holds icons, store the literal string name and render it with `AppIcon`.
5. Nuxt UI's own icons are set in `nuxtUiIcons` in `vite.config.js`. Every key must point to a HugeIcons name, otherwise Nuxt UI falls back to a default icon that is not installed and is fetched from the network.

### Toasts

Use `useAppToast` from `@/components/base/toast`.

```typescript
const toast = useAppToast();

toast.success('Saved');
toast.error('Request failed', { description: 'Try again.' });
```

It offers `success`, `warning` and `error`. Each takes a title and optional `description` and `duration`.

---

## Architecture Rules

### Backend Architecture Rules

#### Controllers

Controllers orchestrate, they don't contain business logic.

```php
// Good - controller delegates to action
class RelayController extends Controller
{
    public function __construct(
        private RequestRelayAction $relayAction
    ) {}

    public function relay(Request $request): JsonResponse
    {
        $relayRequest = RelayRequest::fromRequest($request);
        $relayResponse = $this->relayAction->execute($relayRequest);
        
        return response()->json($relayResponse);
    }
}

// Bad - controller contains business logic
class RelayController extends Controller
{
    public function relay(Request $request): JsonResponse
    {
        // Complex logic here
        $client = new Client();
        $response = $client->request(/* ... */);
        // More logic...
        
        return response()->json($data);
    }
}
```

#### Services

Services handle single business concerns and use dependency injection.

```php
class SchemaExtractorService
{
    public function __construct(
        private FormRequestExtractorStrategy $formRequestStrategy,
        private InlineRequestValidatorExtractorStrategy $inlineStrategy,
    ) {}

    public function extract(ExtractableRoute $route): ?array
    {
        // Single responsibility: extract validation rules
        // Delegates to appropriate strategy
    }
}
```

#### Value Objects and DTOs

Use immutable value objects and DTOs for data transfer and manipulation. Do not add a DTO that only renames the two or three parameters of one action. Pass them as typed parameters instead, as `RenameWorkspaceFolderAction::execute(FolderPath $folder, FolderPath $newName)` does. Keep a DTO for an input with many fields, such as `SaveRequestFileData`.

```php
// Immutable value object
readonly class RelayRequest
{
    public function __construct(
        public string $method,
        public string $url,
        public array $headers,
        public ?array $body,
        public ?AuthorizationType $authorization,
    ) {}
    
    public static function fromRequest(Request $request): self
    {
        return new self(
            method: $request->input('method'),
            url: $request->input('url'),
            headers: $request->input('headers', []),
            body: $request->input('body'),
            authorization: AuthorizationType::tryFrom($request->input('authorization.type')),
        );
    }
}
```

### Frontend Architecture Rules

#### Component Organization

Group related code together and keep components focused.

```vue
<script setup lang="ts">
// 1. Imports
import { ref, computed, onMounted } from 'vue'
import { useRequestStore } from '@/stores/request'

// 2. Props and emits
const props = defineProps<{
  route: Route
}>()

const emit = defineEmits<{
  submit: [request: RequestConfig]
}>()

// 3. Stores and composables
const requestStore = useRequestStore()
const { validatePayload } = useValidation()

// 4. Reactive state
const payload = ref<Record<string, unknown>>({})
const errors = ref<ValidationError[]>([])

// 5. Computed properties
const isValid = computed(() => errors.value.length === 0)

// 6. Methods
const handleSubmit = () => {
  errors.value = validatePayload(payload.value)
  if (isValid.value) {
    emit('submit', { ...payload.value })
  }
}

// 7. Lifecycle hooks
onMounted(() => {
  // Initialize
})
</script>
```

#### State Management

Use appropriate state management strategies:

- **Local state** - Component-specific data.
- **Composables** - Reusable reactive logic.
- **Pinia stores** - Global application state.

```typescript
// Composable for reusable reactive logic
export function useValidation(schema: Schema) {
  const errors = ref<ValidationError[]>([])
  
  const validate = (data: unknown): boolean => {
    errors.value = performValidation(data, schema)
    return errors.value.length === 0
  }
  
  return {
    errors: readonly(errors),
    validate
  }
}

// Store for global state
export const useRequestStore = defineStore('request', () => {
  const currentRequest = ref<RequestConfig | null>(null)
  const history = ref<RequestConfig[]>([])
  
  const setCurrentRequest = (request: RequestConfig) => {
    currentRequest.value = request
    history.value.push(request)
  }
  
  return {
    currentRequest,
    history,
    setCurrentRequest
  }
})
```

---

## Final Notes

### Continuous Improvement

The codebase has undergone multiple refactoring rounds. Some inconsistencies or confusing parts may exist and will be addressed as the project matures.

### Getting Help

- **Architecture questions** - Open a discussion on GitHub.
- **Bug reports** - Open an issue with reproduction steps.
- **Feature proposals** - Start a discussion first to align on approach.

---

### Thank You
