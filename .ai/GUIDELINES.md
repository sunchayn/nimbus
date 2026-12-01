# Nimbus

A Laravel package (`sunchayn/nimbus`). An in-browser API client that extracts validation
rules from host routes, builds JSON schemas, and relays requests from a Vue SPA. PHP 8.2+,
Laravel 10 to 13. Frontend is Vue 3, TypeScript, Tailwind v4. Nimbus has no database,
Eloquent models or migrations of its own.

## Conventions

- Extraction reads source through the AST modules first. It runs only the `rules()` method
  of form requests and the database reads listed in
  `wiki/content/guide/concepts/01-how-routes-are-read.md`. It never runs controllers or
  middleware. New extraction code must not add more runtime execution without a reason.
- Support the matrix in `.github/workflows/php-tests.yml`. Reproduce one cell with
  `composer switch:lNN && composer test`, and keep every `switch:lNN` script.
- The `nesbot/carbon` package spans two majors. The `spatie/laravel-data` and
  `devizzent/cebe-php-openapi` packages are optional, so code that uses them must degrade
  when they are absent.
- PHP code passes PHPStan level 8.
- Add a Strategy class for an interchangeable behaviour family such as extraction, not a
  new branch.

## Structure

- `src/Modules/<Domain>`: logic by domain (`Ast`, `Config`, `Doctor`, `Export`,
  `Extractor`, `Intellisense`, `Magic`, `Mcp`, `Relay`, `Routes`, `Schemas`, `Workspace`).
- `src/Http/Api/<Domain>`, `src/Http/Web/Controllers`: HTTP layer. Routes in
  `routes/api.php` and `routes/web.php`.
- `src/Mcp`: the MCP application, with its server, tools, resources, prompts and HTTP
  transport.
- `src/Console`: Artisan commands. Register through `NimbusServiceProvider`.
- The `Queries/` folder of a module holds read-only AST helpers such as `ClassQuery`. They
  are never Eloquent queries.
- Strategy families live in `Services/<Area>/Strategies` with their interfaces in
  `Contracts`.
- `resources/js`: see each folder's `README.md`. Never edit `interfaces/generated`, run
  `php bin/intellisense`.
- `workbench/`: Testbench dev app with demo routes (`_demo/*`), an OpenAPI file, and
  seeders. Its code uses the `Workbench\` namespace.
- `tests/App` and `tests/Integration` mirror `src`. `tests/E2E` is Playwright and runs
  against `workbench/`. `resources/js/tests` is Vitest.
- Modules are isolated. Cross them through Actions, DTOs, or `Contracts`. Enums, value
  objects, exceptions, collections, queries and shared services may cross too. Never
  import a listener from another module.

## Routes

- The Nimbus routes are internal toolbox endpoints for its own frontend, not a REST API.
- Keep their current paths, route names and controller shapes. REST naming and versioning
  rules do not apply to them.

## Tests

- PHP tests that need the framework extend `Sunchayn\Nimbus\Tests\TestCase`.

## Commands

- `composer test`, `composer test:parallel`, `composer phpstan`, `composer rector`,
  `composer style:fix`
- `composer switch:l10` to `l13`
- `npm run style:check`, `npm run type:check`, `npm run test:run`, `npm run test:e2e`
- `composer build`, `composer serve`: build the `workbench/` app (Testbench) and serve it
  on two servers, ports 8000 and 8001. E2E starts or reuses the same servers through
  Playwright. Demo UI at `/demo`.
- `composer dev`: `composer serve` and `npm run dev` together.
- `php bin/intellisense`: run it when the backend shape behind a TypeScript interface
  changes.

## Git

- The default branch is `base`.
- release-please owns `CHANGELOG.md` and versions. Do not edit them.
- Never build or commit `resources/dist` files in a PR. The release workflow builds and
  commits them. Do not run `npm run build` or `npm run build:dev` to produce a change for
  a PR.

## Documentation

- Update the user pages in `wiki/content/guide` and `wiki/content/troubleshooting` for
  user-facing changes. Update `wiki/content/contributing` for architecture changes.
