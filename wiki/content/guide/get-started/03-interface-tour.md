---
description: "Learn where each part of Nimbus lives."
---

# Interface tour

Learn where each part of Nimbus lives.

![Interface sections](../../assets/empty-client-sections.png)

## Top bar

The top bar holds the global controls.

| Control | Use |
|---|---|
| HTTP Client | Go back to the request screen. |
| Environment menu | Switch the target of your requests. See [Environments](/guide/send-requests/environments). |
| Command palette | Search routes, tabs, and actions. See [Command palette and themes](/guide/organize-and-share/command-palette-and-themes). |
| Toolbox | Open Laravel helpers such as encrypt and decrypt. See [Toolbox](/guide/organize-and-share/toolbox). |
| Links | Open the documentation and the GitHub repository. |
| Settings | Change the theme, the history size, and run the diagnostics. |

Nimbus shows only its own name by default.
Set `display_app_name` to show your application name next to it.

## Routes explorer

The routes explorer is on the left.

![Nested route folders](../../assets/nested-routes.png)

- Routes are grouped by resource. With `nested_folders` they follow the full path.
- The search field filters by path, route name, and Operation ID.
- The filter button filters by method, authentication, and middleware.
- A lock icon marks routes that need authentication.
- A timer icon marks routes with a throttle limit.
- The application switcher is at the bottom when you configure [more than one application](/guide/configuration/multiple-applications).

Hide or show the explorer with `Cmd+B` or `Ctrl+B`.

## Request Builder

Every route you open gets its own tab.
You can open the same route in more than one tab.
Use **New request** to start from a blank tab.

Each tab has an endpoint bar and these sections.

| Section | Use |
|---|---|
| Parameters | Query string parameters. |
| Headers | Request headers. Global headers are included. |
| Body | The payload, based on your validation rules. |
| Authorization | How the request authenticates. |

See [Request builder](/guide/send-requests/request-builder).

## Response Viewer

The response viewer shows the result of the last request in the tab.

- The status bar shows the status, the time, the size, and the history.
- The tabs show the body, the headers, the cookies, and the plain request and response.
- An Insight tab appears for requests sent to your own application.

See [Response viewer](/guide/read-responses/response-viewer), [History](/guide/read-responses/history), and [Insight](/guide/read-responses/insight).

## Keyboard shortcuts

Press `?` to see all shortcuts.

| Mac | Windows and Linux | Action |
|---|---|---|
| `Cmd+K` | `Ctrl+K` | Open the command palette |
| `Cmd+Enter` | `Ctrl+Enter` | Send the request |
| `Cmd+L` | `Ctrl+L` | Focus the endpoint |
| `Cmd+E` | `Ctrl+E` | Open the toolbox |
| `Cmd+B` | `Ctrl+B` | Show or hide the routes |
| `Option+1` to `Option+9` | `Alt+1` to `Alt+9` | Switch to a tab by position |
