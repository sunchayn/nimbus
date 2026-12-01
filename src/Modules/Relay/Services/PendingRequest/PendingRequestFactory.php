<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\Services\PendingRequest;

use GuzzleHttp\Psr7\MultipartStream;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\Enums\EnvironmentIdEnum;
use Sunchayn\Nimbus\Modules\Magic\Actions\PullInsightAction;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Throwable;

/**
 * Creates the pending request that relays a request to its target, before authorization.
 */
class PendingRequestFactory
{
    public const DEFAULT_CONTENT_TYPE = 'application/json';

    public function __construct(private readonly ActiveApplicationResolver $activeApplicationResolver) {}

    public function create(RequestRelayData $requestRelayData, ?string $insightId): PendingRequest
    {
        $queryParameters = $this->resolveQueryParameters(requestRelayData: $requestRelayData);

        $body = $this->resolveBody(requestRelayData: $requestRelayData);

        $headers = $this->buildHeaders(
            requestRelayData: $requestRelayData,
            body: $body,
            insightId: $insightId,
        );

        $pendingRequest = $this->buildBaseRequest(
            requestRelayData: $requestRelayData,
            headers: $headers,
            queryParameters: $queryParameters,
        );

        if ($body === []) {
            return $pendingRequest;
        }

        $contentType = $requestRelayData->headers['content-type'] ?? self::DEFAULT_CONTENT_TYPE;

        return $this->attachBody(
            pendingRequest: $pendingRequest,
            body: $body,
            contentType: $contentType,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveQueryParameters(RequestRelayData $requestRelayData): array
    {
        if (! is_array($requestRelayData->body)) {
            return $requestRelayData->queryParameters;
        }

        if (! $this->sendsBodyAsQuery(method: $requestRelayData->method)) {
            return $requestRelayData->queryParameters;
        }

        return array_merge(
            $requestRelayData->queryParameters,
            $requestRelayData->body,
        );
    }

    /**
     * @return array<string, mixed>|string
     */
    private function resolveBody(RequestRelayData $requestRelayData): array|string
    {
        if (! is_array($requestRelayData->body)) {
            return $requestRelayData->body;
        }

        if (! $this->sendsBodyAsQuery(method: $requestRelayData->method)) {
            return $requestRelayData->body;
        }

        return [];
    }

    private function sendsBodyAsQuery(string $method): bool
    {
        return in_array($method, ['get', 'head'], true);
    }

    /**
     * @param  array<string, mixed>|string  $body
     * @return array<string, string>
     */
    private function buildHeaders(RequestRelayData $requestRelayData, array|string $body, ?string $insightId): array
    {
        $headers = $requestRelayData->headers;

        // If there is a body to send, we remove the Content-Type from the headers
        // as attaching the body sets it again and it would be sent twice. For
        // a multipart body, the header must also hold the generated boundary.
        if ($body !== []) {
            $headers = $this->removeContentType(headers: $headers);
        }

        if ($requestRelayData->isCurrentHost) {
            $headers = $this->addCsrfToken(headers: $headers);
        }

        // The Nimbus headers drive features of the host app, so no other host receives them.
        if (! $requestRelayData->isCurrentHost) {
            return $headers;
        }

        return $this->addNimbusHeaders(
            headers: $headers,
            requestRelayData: $requestRelayData,
            insightId: $insightId,
        );
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function removeContentType(array $headers): array
    {
        return array_filter(
            $headers,
            static fn (string $name): bool => strtolower($name) !== 'content-type',
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Add the CSRF token of the session, unless the headers already carry one.
     *
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function addCsrfToken(array $headers): array
    {
        // Header names are case-insensitive, so we compare them in lowercase.
        $lowercasedHeaders = array_change_key_case($headers);

        if (array_key_exists('x-csrf-token', $lowercasedHeaders)) {
            return $headers;
        }

        if (array_key_exists('x-xsrf-token', $lowercasedHeaders)) {
            return $headers;
        }

        $csrfToken = $this->resolveCsrfToken();

        if ($csrfToken === null) {
            return $headers;
        }

        $headers['X-CSRF-TOKEN'] = $csrfToken;

        return $headers;
    }

    private function resolveCsrfToken(): ?string
    {
        try {
            $token = csrf_token();

            return filled($token) ? $token : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function addNimbusHeaders(array $headers, RequestRelayData $requestRelayData, ?string $insightId): array
    {
        if ($requestRelayData->transactionMode) {
            $headers[strtolower(NimbusHeaderEnum::TransactionMode->value)] = '1';
        }

        if ($requestRelayData->timeTravel !== null) {
            $headers['x-nimbus-time-travel'] = $requestRelayData->timeTravel;
        }

        if ($requestRelayData->resetLimiter) {
            $headers[strtolower(NimbusHeaderEnum::ResetRateLimiter->value)] = '1';
        }

        if ($requestRelayData->sandbox !== '') {
            $headers[strtolower(NimbusHeaderEnum::Sandbox->value)] = $requestRelayData->sandbox;
        }

        if ($insightId !== null) {
            $headers[strtolower(PullInsightAction::HEADER)] = $insightId;
        }

        return $headers;
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $queryParameters
     */
    private function buildBaseRequest(
        RequestRelayData $requestRelayData,
        array $headers,
        array $queryParameters,
    ): PendingRequest {
        $verifySsl = $requestRelayData->verifySsl ?? $this->shouldVerifySsl(requestRelayData: $requestRelayData);

        return Http::withOptions([
            'verify' => $verifySsl,
            'allow_redirects' => $requestRelayData->followRedirects,
        ])
            ->timeout($requestRelayData->timeout)
            ->withHeaders($headers)
            ->withQueryParameters($queryParameters);
    }

    private function shouldVerifySsl(RequestRelayData $requestRelayData): bool
    {
        if ($requestRelayData->environment === EnvironmentIdEnum::Production->value) {
            return true;
        }

        if ($requestRelayData->environment !== EnvironmentIdEnum::Current->value) {
            return false;
        }

        $current = $this->activeApplicationResolver->getEnvironments()[0];

        return $current->detected === EnvironmentIdEnum::Production->value;
    }

    /**
     * @param  array<string, mixed>|string  $body
     */
    private function attachBody(PendingRequest $pendingRequest, array|string $body, string $contentType): PendingRequest
    {
        if (is_array($body) && $this->isMultipart(contentType: $contentType)) {
            return $this->attachMultipartBody(
                pendingRequest: $pendingRequest,
                body: $body,
            );
        }

        $encodedBody = $this->encodeBody(
            body: $body,
            contentType: $contentType,
        );

        return $pendingRequest->withBody(
            $encodedBody,
            contentType: $contentType,
        );
    }

    private function isMultipart(string $contentType): bool
    {
        $mediaType = explode(';', $contentType)[0];

        return strtolower(trim($mediaType)) === 'multipart/form-data';
    }

    /**
     * Attach every field and file as its own multipart part.
     *
     * @param  array<array-key, mixed>  $body
     */
    private function attachMultipartBody(PendingRequest $pendingRequest, array $body): PendingRequest
    {
        $elements = [];

        foreach ($this->flattenMultipartFields($body) as [$name, $value]) {
            $elements[] = $value instanceof UploadedFile
                ? [
                    'name' => $name,
                    'contents' => fopen($value->getRealPath(), 'r'),
                    'filename' => $value->getClientOriginalName(),
                    'headers' => ['Content-Type' => $value->getClientMimeType()],
                ]
                : ['name' => $name, 'contents' => (string) $value];
        }

        // We build the stream here as the header needs to carry its boundary.
        $multipartStream = new MultipartStream($elements);

        return $pendingRequest->withBody(
            $multipartStream,
            contentType: "multipart/form-data; boundary={$multipartStream->getBoundary()}",
        );
    }

    /**
     * Turn nested arrays back into bracket names, such as photos[] and user[avatar].
     *
     * @param  array<array-key, mixed>  $fields
     * @return list<array{string, mixed}>
     */
    private function flattenMultipartFields(array $fields, ?string $prefix = null): array
    {
        $flattened = [];
        $isList = $prefix !== null && array_is_list($fields);

        foreach ($fields as $key => $value) {
            $name = match (true) {
                $prefix === null => (string) $key,
                $isList => $prefix.'[]',
                default => $prefix.'['.$key.']',
            };

            if (is_array($value)) {
                array_push($flattened, ...$this->flattenMultipartFields($value, $name));

                continue;
            }

            $flattened[] = [$name, $value];
        }

        return $flattened;
    }

    /**
     * @param  array<string, mixed>|string  $body
     *
     * @throws RuntimeException
     */
    private function encodeBody(array|string $body, string $contentType): string
    {
        return match (true) {
            is_string($body) => $body,
            str_starts_with(strtolower($contentType), 'application/x-www-form-urlencoded') => http_build_query($body),
            default => json_encode($body) ?: throw new RuntimeException('Cannot parse body.'),
        };
    }
}
