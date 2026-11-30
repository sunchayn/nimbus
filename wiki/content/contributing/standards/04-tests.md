---
description: "Every change needs tests."
---

# Tests

Every change needs tests. Write the smallest failing test first, then the smallest change that passes. Cover the happy path, the failure and the edge cases. The [PHP tests skill](https://github.com/sunchayn/ai-guidelines/blob/base/php/skills/write-php-tests/SKILL.md) and the [Laravel tests skill](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/write-laravel-tests/SKILL.md) are the full version.

## PHP tests

- Unit and functional tests mirror `src` by path under `tests/App`. Add `#[CoversClass(...)]`.
- Pick the lightest kind.
  - Unit tests need no framework. The file ends in `UnitTest.php`.
  - Functional tests need the container, config or routes. The file ends in `FunctionalTest.php`.
  - Integration tests call an entry point, such as an endpoint, an MCP tool or an Artisan command. They live under `tests/Integration`, one entry point per file. The file is named after the entry point and ends in `IntegrationTest.php`.
- Name methods `test_it_does_the_thing` and describe behavior, not implementation.
- Structure each test with `// Arrange`, `// Act` and `// Assert`. Use `// Anticipate` only for mock expectations.
- Resolve the subject with `resolve()`. Use `new` only in dependency free unit tests.
- Prefer `$this->spy()` over `$this->mock()`. Keep every assertion in the assert block.
- Request routes by name, for example `route('nimbus.api.routes')`, and never by a literal URL.
- Real HTTP calls are blocked. Fake every call.
- Never delete or weaken a real test to make a change pass.

- Tests that need the framework extend `Sunchayn\Nimbus\Tests\TestCase`.

## JavaScript tests

- Vitest covers components, stores and composables. See [frontend](/contributing/standards/frontend).
- Playwright covers flows in `tests/E2E`. The specs run against the workbench.

## Running them

Use `composer test -- --filter name` and `npm run test:run -- file` while you work. Finish with `composer test:parallel`. See [commands](/contributing/commands).
