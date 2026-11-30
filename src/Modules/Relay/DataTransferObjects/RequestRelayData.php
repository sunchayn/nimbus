<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\DataTransferObjects;

use Sunchayn\Nimbus\Modules\Config\Enums\EnvironmentIdEnum;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Symfony\Component\HttpFoundation\ParameterBag;

readonly class RequestRelayData
{
    public const DEFAULT_TIMEOUT = 30;

    public const MAX_TIMEOUT = 300;

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|string  $body
     * @param  array<string, string|list<string>>  $queryParameters
     */
    public function __construct(
        public string $method,
        public string $endpoint,
        public AuthorizationCredentials $authorization,
        public array $headers,
        public array|string $body,
        public ParameterBag $cookies,
        public array $queryParameters = [],
        public bool $transactionMode = false,
        public string $environment = EnvironmentIdEnum::Current->value,
        public bool $isCurrentHost = true,
        public bool $followRedirects = true,
        public int $timeout = self::DEFAULT_TIMEOUT,
        public ?bool $verifySsl = null,
        public ?string $timeTravel = null,
        public bool $resetLimiter = false,
        public string $sandbox = '',
    ) {}
}
