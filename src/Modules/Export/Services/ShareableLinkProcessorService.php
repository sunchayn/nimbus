<?php

namespace Sunchayn\Nimbus\Modules\Export\Services;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Decodes and processes shareable link payloads.
 *
 * Decompresses the URL-safe base64 payload and discovers which
 * application the shared route belongs to.
 */
class ShareableLinkProcessorService
{
    /**
     * The newest payload version this class reads.
     * A payload without a version is version 1.
     */
    public const SUPPORTED_VERSION = 1;

    /** @var array<string, mixed>|null */
    protected ?array $decodedPayload = null;

    protected bool $routeExists = true;

    protected ?string $targetApplication = null;

    protected ?string $error = null;

    public function __construct(
        protected Repository $config,
    ) {}

    public function process(string $shareParam): self
    {
        try {
            $this->decodedPayload = $this->decodePayload($shareParam);
            $this->discoverRoute();
        } catch (\Exception $exception) {
            $this->error = $exception->getMessage();
            $this->routeExists = false;
        }

        return $this;
    }

    public function hasPayload(): bool
    {
        return $this->decodedPayload !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getDecodedPayload(): ?array
    {
        return $this->decodedPayload;
    }

    public function routeExists(): bool
    {
        return $this->routeExists;
    }

    public function getTargetApplication(): ?string
    {
        return $this->targetApplication;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    /**
     * @return array{payload: array<string, mixed>|null, routeExists: bool, error: string|null}
     */
    public function toFrontendState(): array
    {
        return [
            'payload' => $this->decodedPayload,
            'routeExists' => $this->routeExists,
            'error' => $this->error,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \RuntimeException
     */
    protected function decodePayload(string $encoded): array
    {
        $base64 = $this->restoreBase64FromUrlSafe($encoded);
        $compressed = $this->decodeBase64($base64);
        $json = $this->decompress($compressed);

        return $this->parseJson($json);
    }

    private function restoreBase64FromUrlSafe(string $encoded): string
    {
        $base64 = strtr($encoded, '-_', '+/');
        $padding = strlen($base64) % 4;

        return $padding > 0
            ? $base64.str_repeat('=', 4 - $padding)
            : $base64;
    }

    private function decodeBase64(string $base64): string
    {
        $decoded = base64_decode($base64, true);

        if ($decoded === false) {
            throw new \RuntimeException('Failed to decode base64 payload');
        }

        return $decoded;
    }

    private function decompress(string $compressed): string
    {
        $json = @gzuncompress($compressed);

        if ($json === false) {
            throw new \RuntimeException('Failed to decompress payload');
        }

        return $json;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJson(string $json): array
    {
        $decoded = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Failed to parse JSON payload: '.json_last_error_msg());
        }

        // A newer version can have another shape, so the version is checked first.
        if (is_array($decoded)) {
            $this->assertSupportedVersion($decoded);
        }

        if (! $this->hasShareableShape($decoded)) {
            throw new \RuntimeException('Payload is not a shareable request');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private function assertSupportedVersion(array $decoded): void
    {
        $version = $decoded['version'] ?? 1;

        if (is_int($version) && $version >= 1 && $version <= self::SUPPORTED_VERSION) {
            return;
        }

        $label = is_scalar($version) ? (string) $version : 'unknown';

        throw new \RuntimeException(
            "This link uses format version {$label}, which this version of Nimbus cannot read. Update Nimbus to open it.",
        );
    }

    private function hasShareableShape(mixed $decoded): bool
    {
        return is_array($decoded)
            && is_string($decoded['method'] ?? null)
            && is_string($decoded['endpoint'] ?? null)
            && is_array($decoded['headers'] ?? null)
            && is_array($decoded['queryParameters'] ?? null)
            && is_array($decoded['body'] ?? null)
            && is_string($decoded['payloadType'] ?? null)
            && is_array($decoded['authorization'] ?? null);
    }

    protected function discoverRoute(): void
    {
        $method = $this->decodedPayload['method'] ?? 'GET';
        $endpoint = $this->decodedPayload['endpoint'] ?? '/';

        $this->searchRouteInOtherApplications($method, $endpoint);

        if ($this->targetApplication !== null) {
            return;
        }

        if ($this->routeExistsInCurrentApplication($method, $endpoint)) {
            return;
        }

        $this->routeExists = false;
    }

    private function routeExistsInCurrentApplication(string $method, string $endpoint): bool
    {
        return $this->findMatchingRoute($method, $endpoint) instanceof Route;
    }

    private function searchRouteInOtherApplications(string $method, string $endpoint): void
    {
        /** @var array<string, array{routes?: array{prefix?: string}}> $applications */
        $applications = $this->config->get('nimbus.applications', []);

        foreach ($applications as $applicationKey => $appConfig) {
            $prefix = $appConfig['routes']['prefix'] ?? 'api';

            if ($this->findMatchingRoute($method, $endpoint, $prefix) instanceof Route) {
                $this->targetApplication = $applicationKey;

                return;
            }
        }
    }

    private function findMatchingRoute(string $method, string $endpoint, ?string $prefix = null): ?Route
    {
        /** @var RouteCollection $routeCollection */
        $routeCollection = RouteFacade::getRoutes();

        foreach ($routeCollection as $route) {
            if ($this->routeMatches($route, $method, $endpoint, $prefix)) {
                return $route;
            }
        }

        return null;
    }

    private function routeMatches(Route $route, string $method, string $endpoint, ?string $prefix = null): bool
    {
        if (! $this->methodMatches($route, $method)) {
            return false;
        }

        $normalizedEndpoint = $this->normalizePath($endpoint);

        if ($prefix !== null && ! str_starts_with($normalizedEndpoint, $this->normalizePath($prefix))) {
            return false;
        }

        return $this->pathMatchesRoutePattern($normalizedEndpoint, $route->uri());
    }

    private function methodMatches(Route $route, string $method): bool
    {
        $routeMethods = array_map('strtoupper', $route->methods());

        return in_array(strtoupper($method), $routeMethods, true);
    }

    private function normalizePath(string $path): string
    {
        return '/'.ltrim($path, '/');
    }

    private function pathMatchesRoutePattern(string $path, string $routeUri): bool
    {
        $normalizedRouteUri = $this->normalizePath($routeUri);
        $pattern = preg_replace('/\{[^}]+\}/', '[^/]+', $normalizedRouteUri);

        return (bool) preg_match('#^'.$pattern.'$#', $path);
    }
}
