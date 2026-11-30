---
description: "Nimbus is a Laravel package with a Vue single page app."
---

# Contributing to Nimbus

Nimbus is a Laravel package with a Vue single page app. This guide helps you make a change that fits the project and passes review.

## What to expect

- Small, focused pull requests are reviewed faster than large ones.
- CI runs PHP tests on every supported PHP and Laravel pair, PHPStan, JS tests, type checks and E2E tests.
- Pint, Rector and ESLint fixes are applied by CI on pull requests from the main repository.
- A maintainer reviews every pull request. Expect questions about naming, tests and compatibility.

## From issue to release

<Steps>

1. Check the open issues. For a large change, open an issue or discussion first and agree on the approach.
2. Fork the repository and create a branch from `base`.
3. Set up your machine with the [local setup](/contributing/local-setup).
4. Make the change and follow the [standards](/contributing/standards/commits-and-pull-requests).
5. Run the checks for the files you changed. The [commands](/contributing/commands) page lists them.
6. Update the docs if behavior changed. See [editing these docs](/contributing/tooling/editing-these-docs).
7. Open a pull request against `base` with a Conventional Commits title.
8. After the merge, release-please opens a release pull request. Merging it publishes the version and builds `resources/dist`.

</Steps>

## Where to start

- New to the code base. Read the [flows](/contributing/how-nimbus-works/route-extraction) and the [module boundaries](/contributing/how-nimbus-works/module-boundaries).
- Writing PHP. Read [PHP](/contributing/standards/php), [tests](/contributing/standards/tests) and [comments](/contributing/standards/comments).
- Writing UI. Read [frontend](/contributing/standards/frontend) and the [design system](/contributing/standards/design-system).
- Using an AI agent. Read [working with AI agents](/contributing/tooling/working-with-ai-agents).

## All pages

- [Local setup](/contributing/local-setup)
- [Commands](/contributing/commands)
- [Route extraction](/contributing/how-nimbus-works/route-extraction)
- [Schema building](/contributing/how-nimbus-works/schema-building)
- [Request relay](/contributing/how-nimbus-works/request-relay)
- [Routes snapshot](/contributing/how-nimbus-works/routes-snapshot)
- [Module boundaries](/contributing/how-nimbus-works/module-boundaries)
- [Commits and pull requests](/contributing/standards/commits-and-pull-requests)
- [PHP](/contributing/standards/php)
- [Frontend](/contributing/standards/frontend)
- [Tests](/contributing/standards/tests)
- [Comments](/contributing/standards/comments)
- [PHP and Laravel support](/contributing/standards/php-and-laravel-support)
- [Design system](/contributing/standards/design-system)
- [Working with AI agents](/contributing/tooling/working-with-ai-agents)
- [Editing these docs](/contributing/tooling/editing-these-docs)
