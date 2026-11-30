---
description: "The repository holds the project's agent setup and pulls shared rules, so every contributor and every agent follows them."
---

# Working with AI agents

The repository holds the agent setup for Nimbus and pulls shared rules from [ai-guidelines](https://github.com/sunchayn/ai-guidelines). Every contributor and every agent follows the same rules. You do not need an agent to contribute. If you use one, this page tells you what it reads.

## What `.ai/` holds

The [`.ai`](https://github.com/sunchayn/nimbus/blob/base/.ai) folder holds the sources of the project. It is managed by [agenteq](https://www.npmjs.com/package/agenteq).

| Path | Content |
| --- | --- |
| `.ai/GUIDELINES.md` | The rules of this project. |
| `.ai/skills` | The skills of this project, one folder each with a `SKILL.md`. |
| `.ai/mcp` | The MCP servers of this project. |
| `.ai/agenteq/remote-sources.json` | The shared repository and the items the project takes from it. |
| `.ai/agenteq/config.json` | Your agents and the location of your clone. It is not committed. |
| `.ai/artifacts` | Plans, audits and other documents written by agents. They are not committed. |

## Generated files

The `CLAUDE.md`, `AGENTS.md` and `.mcp.json` files are generated, and so are the agent folders such as `.claude`. Git ignores them. Do not edit them, because the next sync overwrites your change. Both `composer install` and `composer update` run `npx agenteq sync` for you.

## Where rules come from

Agents read the shared guidelines and the project guidelines together. The project guidelines win when the two disagree. A local skill wins over a shared skill with the same name.

The [shared guidelines](https://github.com/sunchayn/ai-guidelines/blob/base/shared/GUIDELINES.md) cover how an agent behaves. For example, it answers a question before it edits anything, it commits only when asked, and it hands larger work to subagents.

## Change a rule or a skill

<Steps>

1. Decide who needs the change. A rule for Nimbus goes in `.ai`. A rule for every project goes in the [ai-guidelines](https://github.com/sunchayn/ai-guidelines) repository.
2. Edit the guidelines or the `SKILL.md` of the skill.
3. Run `npx agenteq sync`.
4. Commit the source file. The generated files stay out of git.

</Steps>

Keep a skill short. A skill states the steps for one task. Do not copy a rule into two skills. Name the other skill instead.

## Project skills

| Skill | Use it to |
| --- | --- |
| [write-frontend-code](https://github.com/sunchayn/nimbus/blob/base/.ai/skills/write-frontend-code/SKILL.md) | Write Vue, TypeScript and Tailwind code and its tests. |
| [update-doc-screenshots](https://github.com/sunchayn/nimbus/blob/base/.ai/skills/update-doc-screenshots/SKILL.md) | Refresh the screenshots in these docs after a UI change. |
| [record-demo-video](https://github.com/sunchayn/nimbus/blob/base/.ai/skills/record-demo-video/SKILL.md) | Record the demo GIF again after a UI change. |

## Shared skills

| Area | Skills |
| --- | --- |
| Process | [write-plans](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/write-plans/SKILL.md), [orchestrate-subagents](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/orchestrate-subagents/SKILL.md), [finalize-task](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/finalize-task/SKILL.md), [commit-changes](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/commit-changes/SKILL.md), [push-stacked-prs](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/push-stacked-prs/SKILL.md), [update-remote-capability](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/update-remote-capability/SKILL.md) |
| Writing | [use-ubiquitous-language](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/use-ubiquitous-language/SKILL.md), [write-comments](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/write-comments/SKILL.md), [write-docs](https://github.com/sunchayn/ai-guidelines/blob/base/shared/skills/write-docs/SKILL.md) |
| PHP and Laravel | [write-php-code](https://github.com/sunchayn/ai-guidelines/blob/base/php/skills/write-php-code/SKILL.md), [write-php-tests](https://github.com/sunchayn/ai-guidelines/blob/base/php/skills/write-php-tests/SKILL.md), [write-laravel-code](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/write-laravel-code/SKILL.md), [structure-laravel-modules](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/structure-laravel-modules/SKILL.md), [create-action](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/create-action/SKILL.md), [create-endpoint](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/create-endpoint/SKILL.md), [create-mcp-tool](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/create-mcp-tool/SKILL.md), [write-laravel-tests](https://github.com/sunchayn/ai-guidelines/blob/base/laravel/skills/write-laravel-tests/SKILL.md) |
| Packages | [develop-laravel-package](https://github.com/sunchayn/ai-guidelines/blob/base/laravel-package/skills/develop-laravel-package/SKILL.md), [check-package-compatibility](https://github.com/sunchayn/ai-guidelines/blob/base/laravel-package/skills/check-package-compatibility/SKILL.md), [release-laravel-package](https://github.com/sunchayn/ai-guidelines/blob/base/laravel-package/skills/release-laravel-package/SKILL.md) |
| Frontend | [write-typescript-code](https://github.com/sunchayn/ai-guidelines/blob/base/typescript/skills/write-typescript-code/SKILL.md), [write-typescript-tests](https://github.com/sunchayn/ai-guidelines/blob/base/typescript/skills/write-typescript-tests/SKILL.md), [write-vue-code](https://github.com/sunchayn/ai-guidelines/blob/base/vue/skills/write-vue-code/SKILL.md) |
| Design | [design-ux](https://github.com/sunchayn/ai-guidelines/blob/base/design/skills/design-ux/SKILL.md), [design-ui-system](https://github.com/sunchayn/ai-guidelines/blob/base/design/skills/design-ui-system/SKILL.md), [build-landing-page](https://github.com/sunchayn/ai-guidelines/blob/base/design/skills/build-landing-page/SKILL.md), [capture-product-media](https://github.com/sunchayn/ai-guidelines/blob/base/design/skills/capture-product-media/SKILL.md) |

## MCP servers

| Server | Source | Gives the agent |
| --- | --- | --- |
| [nimbus](https://github.com/sunchayn/nimbus/blob/base/.ai/mcp/nimbus/config.json) | This project | The Nimbus MCP server, running against the workbench. |
| context7 | Shared | Current documentation of libraries and tools. |
| github | Shared | Access to GitHub. |

To add a server for this project, add a folder with a `config.json` under `.ai/mcp` and run `npx agenteq sync`. Add only a server that the whole team needs.
