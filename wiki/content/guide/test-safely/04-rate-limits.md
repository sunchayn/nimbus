---
description: "Use the rate limit meter to see how many attempts are left on a throttled route, and reset the limiter when you hit the limit while testing."
---

# Rate limits

Use the rate limit meter to see how many attempts are left on a throttled route, and reset the limiter when you hit the limit while testing.

## See the limit

A route with `throttle` middleware shows a timer icon in the route list. Hover it to read the limit, for example 60 requests per minute.

When a response has `X-RateLimit-Limit` and `X-RateLimit-Remaining` headers, the status bar shows a small meter with the remaining attempts.

<Steps>

1. Send a request to a throttled route.
2. Find the meter in the response status bar.
3. Click it to read the attempts left. If the server sends `Retry-After`, it also shows the seconds until the next attempt.

</Steps>

![The rate limit meter](../../assets/rate-limit-meter.png)

## Reset the limiter

Click **Reset limiter and resend** in the meter popover. Nimbus clears the limiter of the route for the current actor and sends the request again.

- It works on the current host with the Laravel `throttle` middleware.
- It does not work with the Redis throttle middleware.

## Cache store requirement

The limiter needs a cache store that keeps its data between requests. With the `array` or `null` store, every request starts from a full limit, so a count would be misleading. Nimbus checks the `cache.limiter` store, or the default store when that is not set.

When the store forgets its hits, the meter shows **No rate limit** with a warning icon. Switch to a persistent store such as `file`, `database` or `redis` to see real values.

## Related pages

- [Response viewer](/guide/read-responses/response-viewer)
- [Common problems](/troubleshooting/common-problems)
