---
description: "Use the response viewer to read what your application returned, from the body to the cookies and the raw HTTP text."
---

# Response viewer

Use the response viewer to read what your application returned, from the body to the cookies and the raw HTTP text.

![Response viewer](../../assets/response.png)

## Status bar

The status bar shows the status code with its text, the duration and the size of the response. At its end you can find:

- An "Imported" badge when the response comes from a shareable link. See [Shareable Links](/guide/organize-and-share/sharing-and-export).
- The rate limit meter. See [Rate limits](/guide/test-safely/rate-limits).
- The history button. See [History](/guide/read-responses/history).
- The download button. See [Download a response](#download-a-response).

A **Transaction mode** badge appears above the tabs when the request was rolled back. See [Transaction mode](/guide/test-safely/transaction-mode).

## Tabs

| Tab | What it shows |
| --- | --- |
| Response | The body. |
| Headers | The response headers, with a count. |
| Cookies | The cookies the response set, with a count. |
| Plain | The raw request and raw response. |
| Insight | What your application did. Shown only for requests to your own application. See [Insight](/guide/read-responses/insight). |

## Read the body

A JSON body is shown with syntax highlighting. Other bodies are shown as text. Overflowing lines will trigger a **Soft-Wrap** checkbox to enable soft-wrapping.

### Pretty and compact

For a JSON body, a **Pretty** switch above the body formats it. Turn it off to see the body on one compact line.

### Search

Press `Cmd+F` (`Ctrl+F` on Windows and Linux) while the pointer is over the body or the body has focus. A search box opens in the top right corner and highlights the matches.

![Search in a response](../../assets/response-search.png)

- The counter shows the current match and the total.
- Press `Enter` or use the arrows to go to the next match. `Shift+Enter` goes back.
- Press `Esc` to close the search.

### Large bodies

Stored bodies are cut at 256 KB. A cut body shows a **Stored body truncated** notice. Send the request again to see the full body.

### File downloads

When the response is a file, such as a PDF or a CSV, Nimbus forwards it to your browser. The body tab shows a **Download forwarded** notice with the file name, the type and the size.

## Plain tab

The **Plain** tab shows the request as the target received it, then the raw response.

When a request follows redirects, the tab lists one request and response pair for each hop, in order, and then the final pair. Turn **Follow redirects** off in the request options to stop at the first response. See [Request builder](/guide/send-requests/request-builder).

![The Plain tab](../../assets/response-plain-tab.png)

## Cookies

The **Cookies** tab lists the cookies of the response. Use **Copy** to copy them all.

![Cookies](../../assets/cookies.png)

Click **Decrypt** to show the decrypted value of Laravel encrypted cookies, and **Encrypt** to go back to the raw values.

![Decrypted cookies](../../assets/decrypted-cookies.png)

Decryption works on the current host only. On other environments the button is disabled. See [Environments](/guide/send-requests/environments).

## Dump and die responses

When a response comes from `dd()`, Nimbus shows a dump viewer instead of the body. The source file and line that made the dump are shown above it.

![Dump viewer](../../assets/dd-viewer.png)

While you keep sending requests that end in `dd()`, the earlier dumps stay available. Use the arrows to move between them. Use the delete button to remove one, and click it again to confirm. A response that is not a `dd()` response clears the saved dumps.

![Dump viewer with several dumps](../../assets/dd-viewer-pagination.png)

## Download a response

Use the download button at the end of the status bar.

- **Raw response** saves the body as a file. The extension comes from the `Content-Type` header.
- **JSON shape** saves the response type shape that Nimbus resolves from your controllers and resources. It is available for JSON responses only.

The shape follows what your resources do. A collection built from `paginate()`, `simplePaginate()` or `cursorPaginate()` gets the `data`, `links` and `meta` envelope. Keys added with `when()`, `whenLoaded()` or `mergeWhen()` are optional.

![Download options](../../assets/response-download.png)

## Related pages

- [History](/guide/read-responses/history)
- [Insight](/guide/read-responses/insight)
- [Rate limits](/guide/test-safely/rate-limits)
