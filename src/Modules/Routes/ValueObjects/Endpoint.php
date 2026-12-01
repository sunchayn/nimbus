<?php

namespace Sunchayn\Nimbus\Modules\Routes\ValueObjects;

use Illuminate\Support\Str;
use RuntimeException;
use Sunchayn\Nimbus\Modules\Routes\Services\Uri\NonVersionedUri;
use Sunchayn\Nimbus\Modules\Routes\Services\Uri\VersionedUri;

readonly class Endpoint
{
    public const ROOT_RESOURCE = '<root>';

    public const FALLBACK_RESOURCE = 'fallback';

    /**
     * The URI segment that Laravel gives to `Route::fallback()`.
     */
    private const FALLBACK_SEGMENT = '{fallbackPlaceholder}';

    public string $resource;

    /**
     * The URI segment the resource comes from, which differs from the resource for a fallback route.
     */
    private string $resourceSegment;

    public function __construct(
        public string $version,
        string $resource,
        public string $value,
        public ?string $shortUriOverride = null,
    ) {
        $this->resourceSegment = $resource;

        $this->resource = match (true) {
            blank($resource) => self::ROOT_RESOURCE,
            $resource === self::FALLBACK_SEGMENT => self::FALLBACK_RESOURCE,
            default => $resource,
        };
    }

    public static function fromRaw(string $uri, string $routesPrefix, bool $isVersioned, ?string $shortUriOverride = null): self
    {
        $uriObject = $isVersioned
            ? new VersionedUri($uri, routesPrefix: $routesPrefix)
            : new NonVersionedUri($uri, routesPrefix: $routesPrefix);

        return new self(
            version: $uriObject->getVersion(),
            resource: $uriObject->getResource(),
            value: $uri,
            shortUriOverride: $shortUriOverride,
        );
    }

    public function getShortUri(): string
    {
        if ($this->shortUriOverride !== null) {
            return $this->shortUriOverride;
        }

        if ($this->resource === self::ROOT_RESOURCE) {
            return '/';
        }

        // Whole segments are compared, so the prefix `api` never matches the resource `a`.
        $segments = explode('/', $this->value);

        $resourcePosition = array_search($this->resourceSegment, $segments, true);

        if ($resourcePosition === false) {
            throw new RuntimeException('Invalid ValueObject. The `resource` MUST exist in the URI.');
        }

        // To get the short URL, we remove everything before the resource.
        // This will include things like the versioning and the API prefix when provided.
        // @example /rest-api/v1/users/{user} -> /users/{user}
        // @example users/{user} -> /users/{user}
        // @example / -> /
        return Str::start(implode('/', array_slice($segments, $resourcePosition)), '/');
    }

    /**
     * The folder path the endpoint belongs to in the sidebar, one item per level.
     * The last segment is the action and route parameters never become folders.
     *
     * @return non-empty-list<string>
     *
     * @example /users/{user}/posts/list -> ['users']
     * @example /creator/auth/password/reset -> ['creator', 'auth', 'password']
     */
    public function getFolders(): array
    {
        if ($this->resource === self::ROOT_RESOURCE) {
            return [self::ROOT_RESOURCE];
        }

        $segments = explode('/', trim($this->getShortUri(), '/'));

        $folders = array_slice($segments, 0, -1);

        foreach ($folders as $index => $segment) {
            if (str_starts_with($segment, '{')) {
                $folders = array_slice($folders, 0, $index);

                break;
            }
        }

        // A single segment endpoint has no parent folder, so it lives in its resource.
        return $folders === [] ? [$this->resource] : $folders;
    }
}
