---
description: "Fix requests that hang when you run Nimbus with php artisan serve or Laravel Sail."
---

# Single-threaded servers

Fix requests that hang when you run Nimbus with `php artisan serve` or Laravel Sail.

## The problem

These servers handle one request at a time.
When you click **Send**, the relay endpoint makes a second request to your API on the same server.
The server is busy with the first request, so the second one waits until it times out.

When this happens, Nimbus shows an error with the value to use for `base_url`.
`nimbus:doctor` reports it as a warning on the single threaded server check.

## The fix

Run two server processes on different ports.
One serves the Nimbus page and the relay, and the other answers the API requests.

<Steps>

1. Start the first server.

   ```bash
   php artisan serve --port=8000
   ```

2. Start a second server in another terminal.

   ```bash
   php artisan serve --port=8001
   ```

   With Sail, run `./vendor/bin/sail artisan serve --port=8001` for the second one.

3. Set `base_url` in `config/nimbus.php` to the second server.

   ```php
   'base_url' => 'http://127.0.0.1:8001',
   ```

4. Open `http://127.0.0.1:8000/nimbus`.

</Steps>

## Expected result

Requests from Nimbus reach your API through the second server and return normally.

## Other options

A server that handles requests in parallel needs no workaround.
Laravel Herd, Nginx with PHP-FPM, and Apache all work.

## Related

- [How requests are relayed](/guide/concepts/how-requests-are-relayed)
- [Options](/guide/configuration/options)
