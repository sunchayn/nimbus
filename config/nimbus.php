<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nimbus UI Prefix
    |--------------------------------------------------------------------------
    |
    | This value defines the URI prefix for the Nimbus UI. The interface will
    | be accessible at {your-domain}/{prefix}. You may change this to integrate
    | Nimbus into a specific route namespace within your application.
    |
    */

    'prefix' => 'nimbus',

    /*
    |--------------------------------------------------------------------------
    | Nimbus Domain
    |--------------------------------------------------------------------------
    |
    | Set a domain to serve Nimbus on that domain only, such as nimbus.example.test.
    | Leave it null to serve Nimbus on every domain.
    | It applies to the interface, the API and the MCP HTTP endpoint.
    |
    */

    'domain' => null,

    /*
    |--------------------------------------------------------------------------
    | Display Application Name
    |--------------------------------------------------------------------------
    |
    | When enabled, your application's name (config('app.name')) is shown
    | next to the Nimbus brand in the top bar. It is hidden by default.
    |
    */

    'display_app_name' => false,

    /*
    |--------------------------------------------------------------------------
    | Default Application
    |--------------------------------------------------------------------------
    |
    | This value defines the default application that Nimbus will load when
    | no application is specified in the request.
    |
    */

    'default_application' => 'main',

    /*
    |--------------------------------------------------------------------------
    | Allowed Environments
    |--------------------------------------------------------------------------
    |
    | Specifies in which environments Nimbus is enabled. It is recommended
    | to exclude Nimbus from production as some features, such as user
    | impersonation, pose security risks. Use caution when enabling in
    | sensitive environments.
    |
    */

    'allowed_envs' => ['local'],

    /*
    |--------------------------------------------------------------------------
    | Nested Folders
    |--------------------------------------------------------------------------
    |
    | Controls how the sidebar groups routes into folders. When enabled, the
    | URI segments before the action become nested folders. When disabled,
    | every route is listed in a single folder named after the root resource.
    |
    | Examples for the endpoint /api/admin/billing/invoices/list:
    |   - true:  the route is listed in admin > billing > invoices.
    |   - false: the route is listed in admin.
    |
    */

    'nested_folders' => false,

    /*
    |--------------------------------------------------------------------------
    | Base URL
    |--------------------------------------------------------------------------
    |
    | This value defines the base URL of the current host environment, which
    | is the target Nimbus uses when relaying API requests from the UI. It
    | is useful when your API is hosted on a different domain, port, or
    | subpath than the UI itself. It applies to every application.
    |
    | If left null, Nimbus will automatically use the same host and scheme
    | as the incoming request that triggered the relay. This is the
    | recommended default for most deployments where the API and UI share
    | the same origin.
    |
    */

    'base_url' => null,

    /*
    |--------------------------------------------------------------------------
    | Environments
    |--------------------------------------------------------------------------
    |
    | The targets that requests can be sent to. Each key is the environment
    | id, and each entry needs a name and an absolute http or https base_url.
    |
    | Nimbus detects which entry it runs on, using app.url and then app.env,
    | and merges it into the current host environment.
    |
    */

    'environments' => [
        //        'staging' => [
        //            'name' => 'Staging',
        //            'base_url' => 'https://staging.example.com',
        //            'enabled' => false,
        //        ],
        //        'production' => [
        //            'name' => 'Production',
        //            'base_url' => 'https://example.com',
        //            'enabled' => false,
        //        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes Snapshot
    |--------------------------------------------------------------------------
    |
    | When enabled, Nimbus saves the extracted routes to disk and serves them
    | on the next load while none of the files they were built from changed.
    | A change is detected automatically and the routes are extracted again.
    | This is off by default. Turn it on for large applications where
    | extraction takes a noticeable time.
    |
    */

    'snapshot' => false,

    /*
    |--------------------------------------------------------------------------
    | Workspace
    |--------------------------------------------------------------------------
    |
    | When enabled, requests can be saved as small JSON files inside your
    | repository and opened again from the Workspace tab. The files can be
    | committed and shared with your team. It is off by default, so nothing
    | is written to disk until you turn it on.
    |
    | The path is relative to your application root, so the folder always lives
    | inside your application. Requests are saved as you typed them, so use
    | variables for secrets such as tokens and passwords.
    |
    */

    'workspace' => [
        'enabled' => false,
        'path' => '.nimbus',
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Server
    |--------------------------------------------------------------------------
    |
    | These options control what an AI agent can do through the Nimbus MCP
    | server. They set the access level, how requests are sent, and thier limits.
    |
    */

    'mcp' => [
        /*
        |--------------------------------------------------------------------------
        | Access Level
        |--------------------------------------------------------------------------
        | Tell what the agent can do. Each level includes all the ones before it.
        |
        | "read" lists routes and checks payloads.
        | "send" also sends requests to the application.
        | "write" also saves requests in the workspace.
        |
        */

        'level' => 'send',

        /*
        |--------------------------------------------------------------------------
        | Request Driver
        |--------------------------------------------------------------------------
        |
        | Defines how a request is sent.
        |
        | "process" boots a fresh PHP process for each request.
        | "http" sends it to a server that is already running.
        |
        */

        'driver' => 'process',

        /*
        |--------------------------------------------------------------------------
        | HTTP Transport
        |--------------------------------------------------------------------------
        |
        | When enabled, the MCP server is also served over HTTP at the Nimbus
        | prefix followed by /mcp, for requests from the local machine only.
        |
        */

        'http' => false,

        /*
        |--------------------------------------------------------------------------
        | Committed Writes
        |--------------------------------------------------------------------------
        |
        | Requests other than GET and HEAD run inside a database transaction
        | that is rolled back, so the agent does not change your data. When
        | enabled, these requests are not rolled back and keep their changes.
        |
        */

        'allow_committed_writes' => false,

        /*
        |--------------------------------------------------------------------------
        | Remote Environments
        |--------------------------------------------------------------------------
        |
        | When enabled, the agent may send requests to the environments you
        | configured above. Otherwise requests only go to the current host.
        |
        */

        'allow_remote_environments' => false,

        /*
        |--------------------------------------------------------------------------
        | Rate Limit
        |--------------------------------------------------------------------------
        |
        | The most requests the agent may send in one minute. This stops an
        | agent stuck in a loop from flooding your app. Use 0 for no limit.
        |
        */

        'rate_limit' => 60,

        /*
        |--------------------------------------------------------------------------
        | Body Limit
        |--------------------------------------------------------------------------
        |
        | The longest response body returned to the agent, in characters. A
        | longer body is cut to this size. Use 0 to turn the limit off.
        |
        */

        'body_limit' => 20000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Application Configurations
    |--------------------------------------------------------------------------
    |
    | Defines the different applications that Nimbus supports. Each application
    | can have its own route, authentication, and headers configuration.
    |
    */

    'applications' => [
        'main' => [
            'name' => 'Main',

            /*
            |--------------------------------------------------------------------------
            | Route Configuration
            |--------------------------------------------------------------------------
            |
            | These options control how Nimbus identifies and registers application
            | routes. The route configuration determines which endpoints will be
            | analyzed, displayed, or interacted with by Nimbus.
            */

            'routes' => [
                /*
                |--------------------------------------------------------------------------
                | Route Extraction Strategy
                |--------------------------------------------------------------------------
                |
                | Defines how Nimbus discovers and extracts routes for the application.
                | Available strategy options:
                |   - 'auto_detect': Automatically extract routes from Laravel's route
                |                    registry (default). This is the recommended option
                |                    for most applications.
                |   - 'openapi':     Load routes from OpenAPI specification files. This
                |                    requires the 'devizzent/cebe-php-openapi' package to be installed.
                |
                */

                'strategy' => 'auto_detect',

                /*
                |--------------------------------------------------------------------------
                | OpenAPI Configuration
                |--------------------------------------------------------------------------
                |
                | This section contains settings specific to the 'openapi' route
                | extraction strategy. It is only required if the 'strategy' above
                | is set to 'openapi'.
                |
                */

                'openapi' => [
                    /*
                    |--------------------------------------------------------------------------
                    | OpenAPI Specification Files
                    |--------------------------------------------------------------------------
                    |
                    | Maps version identifiers to OpenAPI specification file paths.
                    |
                    | Example:
                    | 'files' => [
                    |     'v1' => base_path('docs/openapi-v1.yaml'),
                    |     'v2' => base_path('docs/openapi-v2.json'),
                    | ],
                    |
                    | For non-versioned APIs, use any key (e.g., 'default'):
                    | 'files' => [
                    |     'default' => base_path('docs/openapi.yaml'),
                    | ],
                    |
                    */

                    'files' => [
                        // 'v1' => base_path('docs/openapi-v1.yaml'),
                    ],

                    /*
                    |--------------------------------------------------------------------------
                    | Show Operation ID
                    |--------------------------------------------------------------------------
                    |
                    | If enabled, Nimbus will display the Operation ID from the OpenAPI
                    | specification instead of the short endpoint URI in the sidebar.
                    |
                    */

                    'show_operation_id' => false,
                ],

                /*
                |--------------------------------------------------------------------------
                | Route Prefix
                |--------------------------------------------------------------------------
                |
                | The prefix used to discover and filter the routes for inclusion in Nimbus.
                | Only routes whose URIs begin with this prefix will be loaded in the UI.
                | Adjust this value if your API endpoints use a different root segment.
                |
                */

                'prefix' => 'api',

                /*
                |--------------------------------------------------------------------------
                | Versioned Routes
                |--------------------------------------------------------------------------
                |
                | Determines whether the routes identified by the prefix should be
                | treated as versioned (for example: /api/v1/users). If enabled, Nimbus
                | automatically detects version segments and handles them separately
                | in the schema representation. Disable this if your routes are flat
                | or non-versioned.
                |
                */

                'versioned' => false,
            ],

            /*
            |--------------------------------------------------------------------------
            | Authentication Configuration
            |--------------------------------------------------------------------------
            |
            | Defines how Nimbus authenticates API requests when interacting with your
            | application routes. The authentication configuration determines which
            | Laravel guard is used and how special authentication modes such as
            | "login as current user" or "impersonate user" are handled.
            |
            */

            'auth' => [

                /*
                |--------------------------------------------------------------------------
                | Authentication Guard
                |--------------------------------------------------------------------------
                |
                | The name of the Laravel authentication guard used for the api endpoints.
                | This guard must be the guard used to authenticate the requests to
                | the API endpoints from the prefix above (nimbus.routes.prefix).
                */

                'guard' => 'web',

                /*
                |--------------------------------------------------------------------------
                | Special Authentication
                |--------------------------------------------------------------------------
                |
                | These settings control Nimbus's advanced authentication modes,
                | such as impersonation or logging in as the current user. Each mode
                | modifies outgoing HTTP requests by injecting appropriate credentials
                | or tokens before they are sent.
                |
                */

                'special' => [

                    /*
                    |--------------------------------------------------------------------------
                    | Authentication Injector
                    |--------------------------------------------------------------------------
                    |
                    | Defines the injector string alias or class used to modify outgoing requests
                    | with authentication credentials.
                    |
                    | Available string aliases:
                    |   - 'actor_header': Sends an unsigned `X-Nimbus-Actor` header (default). Works with any
                    |     guard and any key type, and writes nothing to the database. The header is trusted
                    |     whenever Nimbus is active, so keep `allowed_envs` limited to environments that
                    |     outsiders cannot reach.
                    |   - 'remember_me_cookie': Forwards or generates a Laravel "remember me" cookie. It may
                    |     write a remember token to the user row.
                    |   - 'tymon_jwt': Injects a Bearer token using the `tymon/jwt-auth` package.
                    |
                    | You may also provide a custom FQCN string implementing the
                    | SpecialAuthenticationInjectorContract interface.
                    |
                    */

                    'injector' => 'actor_header',
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | Global Headers
            |--------------------------------------------------------------------------
            |
            | Define any global headers that should be applied to every Nimbus request.
            | Each header value may be defined as either:
            |   - A dynamic generator string alias: '$uuid', '$email', or '$string'.
            |   - A raw primitive value (string, integer, or boolean).
            |
            | Example:
            | 'headers' => [
            |     'X-Request-ID' => '$uuid',
            |     'X-App-Version' => '1.0.0',
            | ],
            |
            */

            'headers' => [],
        ],
    ],
];
