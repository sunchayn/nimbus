---
description: "Use history to go back to any request you sent and to pin the ones you need often."
---

# History

Use history to go back to any request you sent and to pin the ones you need often. This page also covers route filters, which help you find routes in the sidebar.

## Open the history

Nimbus records every request you send with its time, request details and response. The history button sits in the response status bar and appears once you have at least one log.

<Steps>

1. Click the history button in the response status bar.
2. Browse the list or search it.
3. Click a log to restore it.

</Steps>

![History viewer](../../assets/history-viewer.png)

Restoring a log brings back the whole request state.

- The method and the endpoint.
- The headers and the query parameters.
- The body and its type.
- The authorization settings.

Your history stays after a page reload.

## Search and filter

- Type in the search box to match the endpoint path, the status code, the status text, or the text of the request and response bodies.
- Use the **2xx**, **3xx**, **4xx** and **5xx** buttons to show only those status classes.

## Pin a log

Hover a log and click the pin button. Pinned logs stay at the top of the list and are never removed when the history reaches its limit. Click the pin again to unpin.

## Clear the history

Click **Clear** in the history panel, then click **Confirm**. You can also run **Clear history** from the command palette. See [Command palette and themes](/guide/organize-and-share/command-palette-and-themes).

## Limits and storage

- Open **Settings** and change **Maximum history logs** under **Request History**. The value goes from 10 to 1000.
- Nimbus keeps the history in your browser storage, which is small. When it gets too large, the oldest logs are dropped.
- Stored response bodies are cut at 256 KB. A cut body shows a **Stored body truncated** notice.
- When the browser storage is full, Nimbus removes responses from inactive tabs first, then the oldest history, and shows a warning.

## Route filters

The sidebar has a filter button next to the search field. Use it to narrow the route list.

<Steps>

1. Click the filter button.
2. Search the list, move with the arrow keys and press `Enter` to turn a filter on or off. You can click too.
3. Combine filters with the search field.

</Steps>

You can filter by HTTP method, by routes that require authentication, and by middleware. Each option shows how many routes it matches. The button shows how many filters are on, and **Clear** removes them all.

![Route filters](../../assets/route-filters.png)

A lock icon in the route list marks routes that use a known authentication middleware such as `auth`, `auth:sanctum` or `auth.basic`. A timer icon marks routes with `throttle` middleware. See [Rate limits](/guide/test-safely/rate-limits).

## Related pages

- [Response viewer](/guide/read-responses/response-viewer)
- [Request builder](/guide/send-requests/request-builder)
