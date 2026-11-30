---
description: "Give an AI agent access to your routes and let it send requests safely."
---

# MCP server

Nimbus can give an AI agent access to your routes and their request schemas, and let it send requests safely.
The server runs only in the environments listed in `allowed_envs`.

## Install

Run this command in your application.

```bash
php artisan nimbus:mcp --install --write
```

The command adds a `nimbus` entry to `.mcp.json` in your project root.
Agents that read `.mcp.json` start the server on their own with `php artisan nimbus:mcp`.
Leave out `--write` to print the entry and copy it yourself.

## HTTP transport

The server can also run over HTTP, for clients that cannot start a process.
Set `mcp.http` to `true` in `config/nimbus.php`.
It accepts requests from the local machine only, and it follows the `allowed_envs` option like the rest of Nimbus.

## Tools

| Tool | What it does |
|---|---|
| `nimbus_list_applications` | Lists the applications and their settings. |
| `nimbus_list_routes` | Lists and filters routes. |
| `nimbus_describe_route` | Returns the request schema and the required fields of a route. |
| `nimbus_build_payload` | Builds a valid, minimal or invalid sample body. |
| `nimbus_validate_payload` | Checks a body against the schema of a route. |
| `nimbus_decrypt_value` | Decrypts a cookie or a value made by `encrypt()` with the application key. |
| `nimbus_list_environments` | Lists the environments requests can be sent to. |
| `nimbus_send_request` | Sends a request and returns the response. Global headers that use a generator such as `$uuid` are not added, so the agent has to provide them. |
| `nimbus_list_saved_requests` | Lists the requests saved in the [workspace](/guide/organize-and-share/workspaces). |
| `nimbus_run_request` | Sends a saved request. It uses the same safety rules as `nimbus_send_request`. |
| `nimbus_save_request` | Saves a new request file. Credential headers are refused, and an existing file is never replaced. |
| `nimbus_explain_response` | Reports the likely cause of a response, with evidence such as the exception, the validation errors and the logs. |

## Resources and prompts

The resource `nimbus://workspace/requests/{id}` returns a saved request file. Use the request id.

| Prompt | What it asks the agent to do |
|---|---|
| `smoke_test_route` | Describe a route, build a valid payload, send it, and report the result. |
| `check_validation` | Break one rule at a time and report which rules the application enforces. |

## Levels

The `mcp.level` option in `config/nimbus.php` sets what an agent may do.
Each level includes the ones before it.

| Level | What the agent can do |
|---|---|
| `read` | List routes, read schemas, build and check payloads, decrypt values, list saved requests. |
| `send` | Also send requests, run saved requests and explain responses. This is the default. |
| `write` | Also save request files in the workspace. |

## Safety rules for send

- A request that is not `GET` or `HEAD` runs in a database transaction that is rolled back, on every connection. Set `mcp.allow_committed_writes` to `true` to keep the changes. An agent cannot turn this off.
- Requests go to the current host only. Set `mcp.allow_remote_environments` to `true` to allow the environments from the `environments` option. These requests use the `http` driver.

## Drivers

The `mcp.driver` option sets how a request is sent.

| Driver | How it works |
|---|---|
| `process` | Runs the request without a running server. This is the default. |
| `http` | Sends the request over HTTP. It needs a running server. |

## Related

- [Options](/guide/configuration/options)
- [Artisan commands](/guide/configuration/artisan-commands)
- [Workspaces](/guide/organize-and-share/workspaces)
