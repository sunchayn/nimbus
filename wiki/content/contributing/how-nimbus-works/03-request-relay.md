---
description: "The SPA never calls the target API directly."
---

# Request relay

The SPA never calls the target API directly. It posts the request to the relay endpoint, and the package sends it. This gives Nimbus access to HttpOnly cookies, the app key and the Laravel request life cycle.

## The flow

<Flow label="Request relay">
    <FlowStep title="SPA" code="POST /nimbus/api/relay">Posts the built request. The prefix is configurable.</FlowStep>
    <FlowStep title="Validate" code="NimbusRelayController">Builds a RequestRelayData.</FlowStep>
    <FlowStep title="Build the request" code="PendingRequestFactory">Uses the Laravel Http client.</FlowStep>
    <FlowStep title="Authorize" code="AuthorizationHandlerFactory">A created token is revoked after the response.</FlowStep>
    <FlowStep title="Send" code="SendPendingRequestAction">The target application handles the request.</FlowStep>
    <FlowBranch label="Response">
        <FlowStep title="Dump and die" code="DumpAndDieResponse">Shown in the dump viewer.</FlowStep>
        <FlowStep title="Any other response">Used as it is.</FlowStep>
    </FlowBranch>
    <FlowStep title="Collect the result" code="RelayedRequestResponseData">Status, headers, body, cookies, redirects and download.</FlowStep>
    <FlowStep title="Back to the SPA" code="RelayResponseResource" />
</Flow>

## Protecting the API routes

The relay can run a request as any user, so a page on another origin must not be able to call it through the browser of the developer. Every route in `routes/api.php` runs the `RejectCrossSiteRequests` middleware. It answers 403 when the `Sec-Fetch-Site` header is `cross-site`, when the `Origin` header does not match the request host, or when the `X-Nimbus-Client` header is missing. A browser does not let a cross-origin form add that header, so the SPA sends `X-Nimbus-Client: web` on every call. A script that calls these routes with `curl` must send the header too. The name lives in `NimbusHeaderEnum::Client`.

## Why two servers locally

The relay calls the target with HTTP. The PHP built-in server handles one request at a time, so a relay to itself waits forever. The controller detects this and tells the user to set a second `base_url`. The workbench runs on ports 8000 and 8001 for the same reason. See [local setup](/contributing/local-setup).

## Magic features

Magic features work by headers. The relay adds a header, and a listener in the host app reads it. The listeners are registered in `NimbusServiceProvider` on the `RouteMatched` event, so they run before route middleware.

| Feature | Header or piece | What it does |
| --- | --- | --- |
| Actor | `ActorHeaderListener` | Sets the user on a guard for this request only. No session or cookie is written. |
| Transaction mode | `TransactionModeListener` | Opens a transaction on every database connection and rolls it back when the app terminates. |
| Sandbox | `SandboxModeListener` | Fakes mail, notifications, queue or events for one request and reports what was captured. |
| Time travel | `TimeTravelListener` | Moves the app clock for one request. |
| Throttle reset | `ResetRateLimiterListener` and `ResettingThrottleRequests` | Clears the limiter keys before limits are checked. |
| Insights | `InsightCollectorListener` and the collectors in `Services/Insights` | Collects queries, logs, cache, events, jobs, mail, notifications, gates, HTTP calls and exceptions for the request. |

The relay pulls the insight with `PullInsightAction` after the response. Insights come from the current host only, because other hosts do not run Nimbus.

Header names live in `NimbusHeaderEnum` and in the listener constants. Keep the relay and the listener in sync when you add a feature.

## Adding a magic feature

1. Add a listener in `src/Modules/Magic/Listeners` that reads a new header.
2. Register it in `NimbusServiceProvider`.
3. Set the header in `PendingRequestFactory` from a new field on `RequestRelayData`.
4. Add the field to `NimbusRelayRequest` and the SPA request builder.
5. Test the listener on its own and the relay with an integration test.
