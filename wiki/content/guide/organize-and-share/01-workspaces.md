---
description: "Use a workspace to save requests as small JSON files in your repository, so your team shares them through git."
---

# Workspaces

Use a workspace to save requests as small JSON files in your repository, so your team shares them through git.

## Turn it on

The workspace is off by default.

```php
'workspace' => [
    'enabled' => true,
    'path' => '.nimbus',
],
```

The path is relative to your application root. When the workspace is on, a **Workspace** tab appears next to **Routes** in the sidebar.

![The Workspace tab](../../assets/workspace-sidebar.png)

## Save a request

<Steps>

1. Configure your request.
2. Open **Request options** and choose **Save to workspace**.
3. Enter a name, and optionally a folder such as `users/admin`.

</Steps>

A saved request shows **Save changes** and **Save as...** in the same menu. **Save as...** saves a copy under another name. In the Workspace tab, a dot next to a request means it has unsaved changes. Hover the row and click the dot to save.

## Open a request

Click a request in the Workspace tab. Nimbus opens it in a tab, or switches to the tab that already holds it.

## Organize requests

- Click **New folder** to create a folder. Use a slash to nest folders. Names that Windows reserves, such as `con`, `nul`, `aux`, `com1` and `lpt1`, are rejected, with or without an extension like `con.txt`.
- Drag a request onto a folder to move it. Drop it on the empty area of the list to move it to the top level.
- Drag a request or a folder next to its siblings to change the order.
- Right click a request or a folder to rename or delete it. You can also double click a request to rename it.
- Deleting a folder deletes every request inside it.

## Share through git

Commit the workspace folder like any other file. When a teammate pulls it, their Workspace tab shows the same requests. Nimbus can update `nimbus.json` when you open the tab, for example to add a request a teammate created. Commit that change too.

## File format versions

Every request file and `nimbus.json` holds a `version` field. It is `1` today. Nimbus reads a file without the field as version 1, and adds the field the next time it saves the file.

A file with a higher version was written by a newer Nimbus. Nimbus does not read it, and it does not change it. A request file with a higher version is left out of the list, and the Workspace tab names the file and asks you to update Nimbus. A `nimbus.json` with a higher version makes the whole workspace fail to load with the same message.

## Move your open tabs into the workspace

Click the **Move my tabs here** button at the top of the Workspace tab. Nimbus saves every open tab that is not saved yet. Tabs with form data are skipped, and a message lists them.

## Keep secrets out of the files

A request is saved as you typed it, including any token or password. Use variables such as `{{token}}` for secrets, and let each person set them in their own environment. Environment values are never written to the files. See [Environments](/guide/send-requests/environments).

## When the file changed

If the file was changed or deleted after you opened the request, Nimbus does not overwrite it and shows a dialog.

- **Reload** drops your changes and takes the file as it is now. If the file was deleted, the tab is unlinked from it.
- **Overwrite** keeps your changes and writes them over the file, or creates it again if it was deleted.

## Limits

- Form Data bodies cannot be saved yet.
- Files and file parameters are not saved.
- A request file larger than 1 MB is refused.

## Related pages

- [Sharing and export](/guide/organize-and-share/sharing-and-export)
- [Configuration options](/guide/configuration/options)
