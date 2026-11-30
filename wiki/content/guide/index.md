---
description: "Nimbus is an in-browser API client for Laravel that already knows your routes."
---

# Introduction

Nimbus is an in-browser API client for Laravel that already knows your routes.

It reads your routes, validation rules and Spatie data objects from your source code, and builds each request form for you. You send the request as any user, see the queries, logs and events beside the response, and roll back the database changes when you are done.

<Walkthrough video="hB-ackOTGrU">
<video autoplay loop muted playsinline poster="../assets/demo-poster.webp" width="1800" height="938" aria-label="Nimbus filling and sending a request">
<source src="../assets/demo.webm" type="video/webm">
<source src="../assets/demo.mp4" type="video/mp4">
</video>
</Walkthrough>

## Why Nimbus

Clients such as Postman and Bruno run outside your application. You copy each URL by hand, write each JSON body from scratch, refresh tokens, and clean the database after a destructive test. When a response looks wrong, you open another tool to find out why.

Nimbus runs inside your local app, so it already has that information.

- **Your routes become the request form.** Nimbus reads routes, form requests, data objects and inline validation rules to build it.
- **Send as any user.** Pick a user and a guard, and Nimbus authenticates the request.
- **See what happened.** Queries, N+1 warnings, logs, events and `dd()` output appear beside the response.
- **Undo the database changes.** A write request can run inside a transaction that rolls back on every connection you configure.

::: warning Local development only
Nimbus can send requests as any user in your application. Do not enable it on a server that is reachable from the public internet.
:::

## Features

### Build requests from your code

- [Schema and auto-fill](/guide/send-requests/schema-and-auto-fill): check a body against your validation rules, and fill it with test data in one click.
- [OpenAPI](/guide/organize-and-share/openapi): use a specification file for your routes and their schemas.
- [Request builder](/guide/send-requests/request-builder): set parameters, the body, authorization and headers.

### Send as any user

- [Authentication](/guide/send-requests/authentication): act as any user on any guard, and find the user in a search picker.

### Test safely

- [Sandbox mode](/guide/test-safely/sandbox-mode): fake outbound HTTP calls, mail, queued jobs and notifications for one request.
- [Time travel](/guide/test-safely/time-travel): run a request as if it were another date and time.
- [Transaction mode](/guide/test-safely/transaction-mode): roll back the database changes of a request.

### See what happened

- [Insight](/guide/read-responses/insight): read the queries, timings, N+1 warnings, logs and events of a request.
- [Response viewer](/guide/read-responses/response-viewer): read the body, the headers and the cookies, and page through `dd()` output.
- [History](/guide/read-responses/history): search past requests and restore any of them.

### Share your work

- [Workspaces](/guide/organize-and-share/workspaces): keep saved requests as files in your repository, and review them in pull requests.
- [Sharing and export](/guide/organize-and-share/sharing-and-export): send a teammate your exact request with one link.
- [MCP server](/guide/organize-and-share/mcp-server): let an AI agent list your routes, read their schemas and send requests safely.
- [Toolbox](/guide/organize-and-share/toolbox): decrypt session cookies, sign URLs and decode tokens.

## How Nimbus compares

Nimbus is not a documentation generator, a general API client or a replacement for automated tests. Use Scribe or Scramble for public docs, and Postman or Bruno for APIs you do not own.

It does less than a general API client, and it does more inside a Laravel app.

| Capability | Nimbus | Postman, Bruno | Swagger, Scribe | Telescope |
| :--- | :---: | :---: | :---: | :---: |
| Finds routes and rules without setup | **Yes** | No | Yes, as static docs | No |
| Interactive request builder | **Yes** | Yes | Playground only | No |
| Acts as any user on any guard | **Yes** | Manual tokens | No | No |
| Database rollback on all connections | **Yes** | No | No | No |
| Queries and logs beside the response | **Yes** | No | No | Separate dashboard |
| `dd()` interception | **Yes** | Partial, may render HTML | No | Dumps only |
| MCP server for AI agents | **Yes** | Yes | No | No |
| Requests stored in Git | **Yes** | Partial | Not applicable | Not applicable |
| External third party APIs | No | **Yes** | No | Outbound logs only |
| GraphQL, gRPC, WebSockets | No | **Yes** | Partial | No |
| JavaScript test scripts | No | **Yes** | No | No |
| CI collection runner | No | **Yes** | Partial | No |
| Hosted cloud sync and team workspaces | No | **Yes** | Static sites | Self-hosted |
| Public customer documentation | No | No | **Yes** | No |
| Staging and production monitoring | No | Monitors only | No | **Yes** |

## Next steps

1. [Install Nimbus](/guide/get-started/installation). It needs PHP 8.2 or higher and Laravel 10, 11, 12 or 13.
2. [Send your first request](/guide/get-started/your-first-request).
3. [Take a tour of the interface](/guide/get-started/interface-tour).
