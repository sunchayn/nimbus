<?php

namespace Sunchayn\Nimbus\Http\Api\Relay\Requests;

use Closure;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\DataTransferObjects\EnvironmentData;
use Sunchayn\Nimbus\Modules\Config\Enums\EnvironmentIdEnum;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;

class NimbusRelayRequest extends FormRequest
{
    /**
     * The token rule of HTTP for a header name.
     */
    private const HEADER_NAME_PATTERN = "/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/";

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'headers.*.key.regex' => 'A header name can only hold letters, digits and the characters ! # $ % & \' * + - . ^ _ ` | ~.',
        ];
    }

    /**
     * @return array<string, string|object|array<array-key, string|object>>
     */
    public function rules(): array
    {
        return [
            'method' => 'required|string|alpha|max:20',
            'endpoint' => [
                'required',
                'string',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateEndpoint($value, $fail),
            ],
            'environment' => [
                'sometimes',
                'nullable',
                'string',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateEnvironment($value, $fail),
            ],
            'authorization' => 'sometimes|array',
            'authorization.type' => [
                'required_with:authorization',
                Rule::in(AuthorizationTypeEnum::cases()),
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateAuthorizationTypeForHost($value, $fail),
            ],
            'authorization.value' => [
                'sometimes',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateAuthorizationValue($value, $fail),
            ],
            'authorization.guard' => 'sometimes|nullable|string',
            'authorization.abilities' => 'sometimes|nullable|string',
            'body' => 'sometimes',
            'options' => 'sometimes|array',
            'options.follow_redirects' => 'sometimes|boolean',
            'options.timeout' => 'sometimes|integer|min:1|max:'.RequestRelayData::MAX_TIMEOUT,
            'options.verify_ssl' => 'sometimes|boolean',
            'headers' => 'sometimes|array',
            'headers.*' => 'array',
            'headers.*.key' => [
                'required',
                'string',
                'regex:'.self::HEADER_NAME_PATTERN,
            ],
            'headers.*.value' => [
                'required',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateHeaderValue($value, $fail),
            ],
        ];
    }

    public function toRequestRelayData(): RequestRelayData
    {
        /**
         * @var array{
         *     headers?: array<array-key, array{key: string, value: string}>,
         *     method: string,
         *     endpoint: string,
         *     authorization?: array{type: string, value?: string|array{username: string, password: string}|null, guard?: string|null, abilities?: string|null},
         *     body: mixed,
         *     options?: array{follow_redirects?: bool, timeout?: int, verify_ssl?: bool},
         * } $data
         **/
        $data = $this->validated();

        // Header names are case-insensitive, so names are lowercased first and repeated names are joined.
        /** @var Collection<string, string> $headers */
        $headers = collect($data['headers'] ?? [])
            ->groupBy(fn (array $header): string => strtolower($header['key']))
            ->map(fn (Collection $group): string => $group->pluck('value')->implode(', '));

        $headers->when(
            ! $headers->has('accept'),
            fn () => $headers->put('accept', 'application/json'),
        );

        $headers->when(
            ! $headers->has('user-agent') && $this->userAgent() !== null,
            fn () => $headers->put('user-agent', (string) $this->userAgent()),
        );

        [
            'endpoint' => $endpoint,
            'queryParameters' => $queryParameters,
        ] = $this->extractAndRemoveQueryParametersFromEndpoint($data['endpoint']);

        $transactionMode = $this->header('X-Nimbus-Transaction-Mode') === '1';

        return new RequestRelayData(
            method: strtolower($data['method']),
            endpoint: $endpoint,
            authorization: array_key_exists('authorization', $data)
                ? new AuthorizationCredentials(
                    type: AuthorizationTypeEnum::from($data['authorization']['type']),
                    value: $data['authorization']['value'] ?? null,
                    guard: $data['authorization']['guard'] ?? null,
                    abilities: $this->parseAbilities($data['authorization']['abilities'] ?? null),
                )
                : AuthorizationCredentials::none(),
            headers: $headers->all(),
            body: $this->getBody(),
            cookies: $this->cookies,
            queryParameters: $queryParameters,
            transactionMode: $transactionMode,
            environment: $this->environmentId(),
            isCurrentHost: $this->targetsCurrentHost(),
            followRedirects: $data['options']['follow_redirects'] ?? true,
            timeout: $data['options']['timeout'] ?? RequestRelayData::DEFAULT_TIMEOUT,
            verifySsl: $data['options']['verify_ssl'] ?? null,
            timeTravel: $this->timeTravel(),
            resetLimiter: $this->header(NimbusHeaderEnum::ResetRateLimiter->value) === '1',
            sandbox: (string) $this->header(NimbusHeaderEnum::Sandbox->value),
        );
    }

    public function environmentId(): string
    {
        $environment = $this->input('environment');

        return is_string($environment) && $environment !== '' ? $environment : EnvironmentIdEnum::Current->value;
    }

    public function targetsCurrentHost(): bool
    {
        $endpoint = $this->input('endpoint');

        return is_string($endpoint) && resolve(ActiveApplicationResolver::class)->isCurrentHost($endpoint);
    }

    private function validateEndpoint(mixed $endpoint, Closure $fail): void
    {
        $parts = is_string($endpoint) ? parse_url($endpoint) : false;

        if ($parts === false) {
            $fail('The endpoint is not a valid URL.');

            return;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            $fail('The endpoint must be an absolute URL that uses the http or https scheme.');

            return;
        }

        if (($parts['host'] ?? '') === '') {
            $fail('The endpoint must include a host.');

            return;
        }

        try {
            new Uri((string) $endpoint);
        } catch (MalformedUriException) {
            $fail('The endpoint is not a valid URL.');
        }
    }

    private function validateEnvironment(mixed $environment, Closure $fail): void
    {
        if (! is_string($environment) || in_array($environment, [EnvironmentIdEnum::Current->value, EnvironmentIdEnum::Custom->value], true)) {
            return;
        }

        $configured = collect(resolve(ActiveApplicationResolver::class)->getEnvironments())
            ->first(static fn (EnvironmentData $environmentData): bool => $environmentData->id === $environment);

        if ($configured === null) {
            $fail(sprintf('The environment `%s` is not configured. Add it to `environments` in config/nimbus.php.', $environment));

            return;
        }

        if (! $configured->enabled) {
            $fail(sprintf('The environment `%s` is disabled. Set `enabled` to true in config/nimbus.php to send requests to it.', $environment));
        }
    }

    private function validateAuthorizationTypeForHost(mixed $type, Closure $fail): void
    {
        $nimbusTypes = [
            AuthorizationTypeEnum::CurrentUser->value,
            AuthorizationTypeEnum::Impersonate->value,
            AuthorizationTypeEnum::Token->value,
        ];

        if (in_array($type, $nimbusTypes, true) && ! $this->targetsCurrentHost()) {
            $fail('This authorization type is only available for the current host.');
        }
    }

    private function validateAuthorizationValue(mixed $value, Closure $fail): void
    {
        $type = $this->input('authorization.type');

        $needsString = [
            AuthorizationTypeEnum::Bearer->value => 'The bearer token must be a string.',
            AuthorizationTypeEnum::Impersonate->value => 'The user ID to impersonate must be a string.',
            AuthorizationTypeEnum::Token->value => 'The user ID to create a token for must be a string.',
        ];

        if (is_string($type) && array_key_exists($type, $needsString) && ! is_string($value) && ! is_int($value)) {
            $fail($needsString[$type]);

            return;
        }

        $isBasicShape = is_array($value)
            && is_string($value['username'] ?? null)
            && is_string($value['password'] ?? null);

        if ($type === AuthorizationTypeEnum::Basic->value && ! $isBasicShape) {
            $fail('The basic auth credentials must hold a username and a password.');
        }
    }

    private function validateHeaderValue(mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            $fail('A header value must be a string.');

            return;
        }

        if (preg_match('/[\r\n]/', (string) $value) === 1) {
            $fail('A header value cannot hold a line break.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getBody(): string|array
    {
        $body = $this->validated('body');

        if (! filled($body)) {
            return [];
        }

        // A binary body arrives as a single uploaded file and is sent as its raw bytes.
        if ($body instanceof UploadedFile) {
            return (string) file_get_contents($body->getRealPath());
        }

        // Only a JSON object or list is decoded, so a typed value such as false or 0 is sent as written.
        $decoded = is_string($body) ? json_decode($body, true) : null;

        return is_array($decoded) ? $decoded : $body;
    }

    private function timeTravel(): ?string
    {
        $value = $this->header('X-Nimbus-Time-Travel');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Abilities arrive as one comma separated string.
     *
     * @return list<string>
     */
    private function parseAbilities(mixed $abilities): array
    {
        if (! is_string($abilities)) {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode(',', $abilities)), fn (string $ability): bool => $ability !== ''));
    }

    /**
     * @return array{endpoint: string, queryParameters: array<string, string|list<string>>}
     */
    private function extractAndRemoveQueryParametersFromEndpoint(string $endpoint): array
    {
        $urlParts = parse_url($endpoint);

        if (! $urlParts) {
            return [
                'endpoint' => $endpoint,
                'queryParameters' => [],
            ];
        }

        $cleanEndpoint = (array_key_exists('scheme', $urlParts) ? $urlParts['scheme'].'://' : '')
            .(array_key_exists('host', $urlParts) ? $urlParts['host'] : '')
            .(array_key_exists('port', $urlParts) ? ':'.$urlParts['port'] : '')
            .(array_key_exists('path', $urlParts) ? $urlParts['path'] : '');

        $queryParameters = array_key_exists('query', $urlParts)
            ? $this->parseQueryString($urlParts['query'])
            : [];

        return [
            'endpoint' => $cleanEndpoint,
            'queryParameters' => $queryParameters,
        ];
    }

    /**
     * Splits on the first equals sign only, so values such as base64 padding survive.
     * The result is decoded because the HTTP client encodes the parameters again.
     *
     * @return array<string, string|list<string>>
     */
    private function parseQueryString(string $query): array
    {
        $parameters = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');

            $key = urldecode($key);
            $value = urldecode($value);

            if (str_ends_with($key, '[]')) {
                $name = substr($key, 0, -2);

                $parameters[$name] = [...(array) ($parameters[$name] ?? []), $value];

                continue;
            }

            $parameters[$key] = $value;
        }

        return $parameters;
    }
}
