<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\DataTransferObjects;

use GuzzleHttp\TransferStats;
use Psr\Http\Message\ResponseInterface;
use Sunchayn\Nimbus\Modules\Relay\ValueObjects\StatusCode;

readonly class RedirectHopData
{
    /**
     * @param  array<string, string[]>  $headers
     */
    public function __construct(
        public SentRequestData $request,
        public int $statusCode,
        public string $statusText,
        public array $headers,
    ) {}

    /**
     * Describe the hop of a transfer. Returns null when the transfer received no response.
     */
    public static function tryFromTransfer(TransferStats $transfer): ?self
    {
        $response = $transfer->getResponse();

        if (! $response instanceof ResponseInterface) {
            return null;
        }

        $statusCode = new StatusCode($response->getStatusCode());

        return new self(
            request: SentRequestData::fromPsrRequest($transfer->getRequest()),
            statusCode: $statusCode->value,
            statusText: $statusCode->toText(),
            headers: $response->getHeaders(),
        );
    }
}
