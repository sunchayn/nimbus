---
description: "Install Nimbus in a Laravel application and open it in the browser."
---

# Installation

Install Nimbus in a Laravel application and open it in the browser.

## Requirements

- PHP 8.2 or higher.
- Laravel 10, 11, 12, or 13.
- A web server that can handle two requests at the same time. See the note below.

## Install

<Steps>

1. Install the package with Composer.

   ```bash
   composer require sunchayn/nimbus --dev
   ```

2. Publish the interface assets.

   ```bash
   php artisan vendor:publish --tag=nimbus-assets
   ```

3. Optionally, publish the configuration file.

   ```bash
   php artisan vendor:publish --tag=nimbus-config
   ```

   The configuration is published to `config/nimbus.php`.
   You can skip this step if the defaults work for you.

</Steps>


::: warning Caution
If you install Nimbus as a regular dependency instead of a dev dependency, keep it out of production with `allowed_envs`.
:::

## Open Nimbus

Start your application and open this address in the browser.

```
http://your-app.test/nimbus
```

The `nimbus` part is the `prefix` option.
You can change it in the [configuration](/guide/configuration/options).

::: warning Single-threaded servers
`php artisan serve` and Laravel Sail serve one request at a time, so Nimbus cannot relay requests to your own app.
Use Herd, Nginx, Apache, or follow the [single-threaded servers guide](/troubleshooting/single-threaded-servers).
:::

## Where Nimbus is enabled

Nimbus only registers its routes in the environments listed in `allowed_envs`.
The default is `local`. If you open the page in another environment, you get a 404.

See [Options](/guide/configuration/options) before you add an environment to the list.

## Check the setup

Run the doctor command to find setup problems.

```bash
php artisan nimbus:doctor
```

See [Artisan commands](/guide/configuration/artisan-commands) for what it checks.

## Related

- [Your first request](/guide/get-started/your-first-request)
- [Options](/guide/configuration/options)
- [Troubleshooting](/troubleshooting/)
