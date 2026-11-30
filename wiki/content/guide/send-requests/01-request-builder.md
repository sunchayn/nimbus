---
description: "Use the request builder to set up a request for a route and send it to your application."
---

# Request builder

Use the request builder to set up a request for a route and send it to your application.

## Send a request

<Steps>

1. Click a route in the sidebar. It opens in its own request tab with the method and path already set.
2. Fill in the route parameters. A parameter such as `{user}` is part of the endpoint, and Nimbus selects it when you click it. If one is still empty, a warning lists the missing parameters and the model each one is bound to.
3. Add query parameters, headers, a body and an authorization as needed. The tabs are described below.
4. Click **Send** or press `Cmd+Enter` (`Ctrl+Enter`).
5. Read the result in the response viewer. See [Response viewer](/guide/read-responses/response-viewer).

</Steps>

## Endpoint bar

The endpoint bar holds the method list, the endpoint and the **Send** button.

- The method list groups the methods the route supports.
- You can use environment variables and dynamic variables in the endpoint. See [Environments](/guide/send-requests/environments) and [Value generators and variables](/guide/send-requests/value-generators-and-variables).

## Request tabs

Each route you open gets its own tab above the builder. You can open the same route more than once.

- Click **New request** to start from a blank tab.
- Right click a tab, or use its menu, to close it, close the other tabs, close the tabs to the left or right, rename it, pin it, or share it.
- Press `Alt+1` to `Alt+9` (`Option+1` to `Option+9` on macOS) to switch tabs by position.
- Press `Cmd+B` (`Ctrl+B`) to hide or show the route list.

## Builder tabs

### Parameters

Add query string parameters as key and value rows. The tab shows how many rows you have. A `GET` route with no body gets its query parameters from the controller when Nimbus can find them.

See [Schema and auto-fill](/guide/send-requests/schema-and-auto-fill).

### Body

Pick a body type from the list. Nimbus chooses one from the route and you can change it.

| Type | What it sends |
| --- | --- |
| Empty | No body. |
| JSON | A JSON editor with schema checks. |
| Plain Text | Text as it is. |
| Form Data | Rows of text or files, sent as `multipart/form-data`. |
| Form URL Encoded | Rows of text, sent as `application/x-www-form-urlencoded`. |
| HTML | Text with `text/html` as the content type. |
| XML | Text with `application/xml` as the content type. |
| Binary | One file as the raw body. |

For HTML, XML and Binary, Nimbus sets the `Content-Type` header unless you set one yourself. A binary file is not kept after a page reload, so pick it again.

`GET` and `HEAD` requests send body fields as query parameters.

### Upload files

<Steps>

1. Open the **Body** tab and choose **Form Data**.
2. Click **Add** to create a row.
3. Change the row type from **Text** to **File**.
4. Enter the field name and click **Choose file**.
5. Send the request.

</Steps>

Each row holds one file. To send several files, add one row per file and use a name such as `photos[]` or `photos[0]`.

- After a page reload, a row shows `name (select the file again)` and the file is not sent until you pick it again.
- History and shareable links keep the file name only.
- The limits of your application apply, such as `upload_max_filesize` and `post_max_size` in `php.ini`.

### Authorization

Choose how the request authenticates.

See [Authentication](/guide/send-requests/authentication).

### Headers

Add custom headers. Headers from your configuration are added to each new tab.

See [Global headers](/guide/send-requests/global-headers).

## Request options

The **Request options** button at the end of the endpoint bar opens a menu with settings for the current request.

![The request options menu](../../assets/request-options-menu.png)

| Option | What it does |
| --- | --- |
| Transaction mode | Rolls back database changes. See [Transaction mode](/guide/test-safely/transaction-mode). |
| Sign URL | Signs the URL for routes with the `signed` middleware. Shown only for those routes. See [Authentication](/guide/send-requests/authentication). |
| Follow redirects | On by default. Turn it off to see the redirect response itself. |
| Verify SSL | On for production targets and off for other targets. Change it for the current request. |
| Timeout (seconds) | 30 by default. Accepts 1 to 300. |
| Set current time | Runs the request at a chosen time. See [Time travel](/guide/test-safely/time-travel). |
| Sandbox | Fakes mail, notifications, queued jobs or events. See [Sandbox mode](/guide/test-safely/sandbox-mode). |
| Save to workspace | Saves the request to your repository. Shown when the workspace is on. See [Workspaces](/guide/organize-and-share/workspaces). |
| Export to cURL, Export as code, Copy shareable link | See [Sharing and export](/guide/organize-and-share/sharing-and-export). |

## Defaults for new requests

Open **Settings** to choose the default body type and the default authorization type for new requests. The body type can also stay on automatic, which follows the route.

## Related pages

- [Schema and auto-fill](/guide/send-requests/schema-and-auto-fill)
- [Value generators and variables](/guide/send-requests/value-generators-and-variables)
- [Response viewer](/guide/read-responses/response-viewer)
