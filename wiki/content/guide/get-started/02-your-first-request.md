---
description: "Send a request to one of your routes and read the response."
---

# Your first request

Send a request to one of your routes and read the response.

## Before you start

- Nimbus is [installed](/guide/get-started/installation) and open in the browser.
- Your application has at least one route that starts with `api`.

## Steps

<Steps>

1. Open `/nimbus` in the browser.

   You see an empty client with the route list on the left.

   ![Empty client](../../assets/empty-client.png)

2. Find a route in the list.

   Routes are grouped by resource, such as `users`.
   Type in the search field to filter by path, route name, or Operation ID.

   ![Routes list](../../assets/routes.png)

3. Click the route.

   Nimbus opens it in a new tab.
   The method and the endpoint are already filled in.

4. Fill in the request.

   Replace route parameters such as `{user}` in the endpoint.
   Open the **Body** tab to see the fields Nimbus found in your validation rules.
   Click **Auto Fill** to fill them with test data.

   ![Request builder](../../assets/request-builder.png)

5. Choose how to authenticate.

   Open the **Authorization** tab if the route needs a user.
   The routes that need authentication have a lock icon.
   See [Authentication](/guide/send-requests/authentication).

6. Click **Send**, or press `Cmd+Enter` on macOS or `Ctrl+Enter` on Windows and Linux.

</Steps>

## What you see

The response area shows the status code, the time, the headers, and the body.

![Response](../../assets/response.png)

If the request breaks your validation, the response lists the errors, and you can fix the form and send again.

## Next steps

- [Interface tour](/guide/get-started/interface-tour)
- [Request builder](/guide/send-requests/request-builder)
- [Schema and auto-fill](/guide/send-requests/schema-and-auto-fill)
- [Response viewer](/guide/read-responses/response-viewer)
