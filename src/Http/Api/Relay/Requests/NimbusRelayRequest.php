<?php

namespace Sunchayn\Nimbus\Http\Api\Relay\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Sunchayn\Nimbus\Modules\Config\Enums\EnvironmentIdEnum;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;

class NimbusRelayRequest extends FormRequest
{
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
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateEndpointScheme($value, $fail),
            ],
            'environment' => 'sometimes|nullable|string',
            'authorization' => 'sometimes|array',
            'authorization.type' => [
                'required_with:authorization',
                Rule::in(AuthorizationTypeEnum::cases()),
                Rule::when(
                    condition: ! $this->isCurrentHost(),
                    rules: [
                        Rule::notIn([
                            AuthorizationTypeEnum::CurrentUser->value,
                            AuthorizationTypeEnum::Impersonate->value,
                            AuthorizationTypeEnum::Token->value,
                        ]),
                    ],
                ),
            ],
            'authorization.value' => 'sometimes',
            'authorization.guard' => 'sometimes|nullable|string',
            'authorization.abilities' => 'sometimes|nullable|string',
            'body' => 'sometimes',
            'options' => 'sometimes|array',
            'options.follow_redirects' => 'sometimes|boolean',
            'options.timeout' => 'sometimes|integer|min:1|max:'.RequestRelayData::MAX_TIMEOUT,
            'options.verify_ssl' => 'sometimes|boolean',
            'headers' => 'sometimes',
            'headers.*.key' => 'required|string',
            'headers.*.value' => 'required',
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
            isCurrentHost: $this->isCurrentHost(),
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

    public function isCurrentHost(): bool
    {
        return $this->environmentId() === EnvironmentIdEnum::Current->value;
    }

    private function validateEndpointScheme(mixed $endpoint, Closure $fail): void
    {
        $scheme = is_string($endpoint) ? parse_url($endpoint, PHP_URL_SCHEME) : null;

        if ($scheme !== null && ! in_array(strtolower((string) $scheme), ['http', 'https'], true)) {
            $fail('The endpoint must use the http or https scheme.');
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
