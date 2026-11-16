---
description: "Use the command palette and keyboard shortcuts to work without the mouse, and use themes to change how Nimbus looks."
---

# Command palette and themes

Use the command palette and keyboard shortcuts to work without the mouse, and use themes to change how Nimbus looks.

## Command palette

Press `Cmd+K` (`Ctrl+K` on Windows and Linux), or click the command icon in the top bar.

![The command palette](../../assets/command-palette.png)

Type to search. The palette has four groups.

| Group | What it holds |
| --- | --- |
| Actions | Commands you can run. |
| Open tabs | Your request tabs. Select one to switch to it. |
| Routes | Every route. Select one to open it in a tab. |
| Environments | Environments to switch to, and other applications when you have more than one. |

These actions are available.

- **New tab** switches the palette to a route search, so you can open a route.
- **Close tab**.
- **Toggle transaction mode**.
- **Copy as code**, which copies the cURL command of the current request.
- **Toggle theme**, which switches between light and dark.
- **Open toolbox**.
- **Open settings**.
- **Clear history**. Select it twice to confirm.

## Keyboard shortcuts

Press `?` anywhere to open the list of shortcuts. The top bar also has a **Keyboard shortcuts** button.

![The shortcuts list](../../assets/shortcuts-dialog.png)

| Mac | Windows and Linux | Action |
| --- | --- | --- |
| `Cmd+K` | `Ctrl+K` | Open the command palette |
| `Cmd+E` | `Ctrl+E` | Open the toolbox |
| `Cmd+Enter` | `Ctrl+Enter` | Send the request |
| `Cmd+L` | `Ctrl+L` | Focus the endpoint |
| `Cmd+B` | `Ctrl+B` | Show or hide the routes |
| `Option+1` to `Option+9` | `Alt+1` to `Alt+9` | Switch to a tab by position |
| `?` | `?` | Show the shortcuts |

Some browsers keep `Cmd+L` or `Ctrl+L` for themselves. Use the command palette in that case.

Two more shortcuts work in specific places. Press `Shift` twice in a value field to open the value generator, and press `Cmd+F` (`Ctrl+F`) over a response body to search it. See [Value generators and variables](/guide/send-requests/value-generators-and-variables) and [Response viewer](/guide/read-responses/response-viewer).

## Themes

<Steps>

1. Open **Settings** from the top bar.
2. Under **Appearance**, pick a theme card.

</Steps>

![The theme picker](../../assets/theme-picker.png)

| Theme | Look |
| --- | --- |
| System | Follows your device and switches between light and dark. |
| Light | The standard light theme. |
| Dark | The standard dark theme. |
| Solarized Light | Warm cream surfaces with deep teal text. |
| Solarized Dark | Deep teal surfaces with soft cream text. |
| Sakura | Soft pink surfaces with dark plum text. |

## Show the application name

By default the top bar shows only the Nimbus name. Set `display_app_name` to `true` in `config/nimbus.php` and the top bar reads `Nimbus / Your App`, using `config('app.name')`.

```php
'display_app_name' => true,
```

## Related pages

- [Toolbox](/guide/organize-and-share/toolbox)
- [Configuration options](/guide/configuration/options)
