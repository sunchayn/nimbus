---
description: "Start with the doctor command."
---

# Troubleshooting

Start with the doctor command.

```bash
php artisan nimbus:doctor
```

It checks the configuration, the snapshot folder, the app key, the authentication guard, the single-threaded server problem, and the base URL.
The same checks run from the **Diagnostics** button on the settings page.
Fix every line marked `FAILED` first.

## Find your problem

| Symptom | Page |
|---|---|
| Requests hang and time out | [Single-threaded servers](/troubleshooting/single-threaded-servers) |
| The page returns a 404 | [Interface does not load](/troubleshooting/common-problems#the-interface-does-not-load) |
| The page loads but looks broken | [Interface does not load](/troubleshooting/common-problems#the-interface-does-not-load) |
| Routes are missing | [Routes do not appear](/troubleshooting/common-problems#routes-do-not-appear) |
| Routes are outdated | [Routes do not appear](/troubleshooting/common-problems#routes-do-not-appear) |
| Requests fail before reaching your API | [The relay does not work](/troubleshooting/common-problems#the-relay-does-not-work) |
| You get 401 or 403 | [Authentication problems](/troubleshooting/common-problems#authentication-problems) |
| The form shows errors on a valid payload | [Schema validation errors](/troubleshooting/common-problems#schema-validation-errors) |

## Before you ask for help

<Steps>

1. Run `php artisan nimbus:doctor`.
2. Check the browser console for errors.
3. Check that your PHP and Laravel versions meet the [requirements](/guide/get-started/installation).
4. Search the [GitHub issues](https://github.com/sunchayn/nimbus/issues).
5. Open an issue, or ask in the [discussions](https://github.com/sunchayn/nimbus/discussions).

</Steps>
