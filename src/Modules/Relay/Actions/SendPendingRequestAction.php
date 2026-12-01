<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\Actions;

use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PendingRequestSendResult;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\Responses\DumpAndDieResponse;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandlerFactory;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\RevokesAfterResponse;

/** @final */
class SendPendingRequestAction
{
    public const NANOSECONDS_PER_MILLISECOND = 1_000_000;

    public function __construct(private readonly AuthorizationHandlerFactory $authorizationHandlerFactory) {}

    public function execute(PendingRequest $pendingRequest, RequestRelayData $requestRelayData): PendingRequestSendResult
    {
        $authorizationHandler = $this
            ->authorizationHandlerFactory
            ->create(
                authorizationCredentials: $requestRelayData->authorization,
                isCurrentHost: $requestRelayData->isCurrentHost,
            );

        $authorizedRequest = $authorizationHandler->authorize($pendingRequest);

        $transfers = [];

        $recordedRequest = $this->recordTransfers(
            pendingRequest: $authorizedRequest,
            transfers: $transfers,
        );

        $startTime = hrtime(true);

        try {
            $response = $this->sendPendingRequest(
                pendingRequest: $recordedRequest,
                requestRelayData: $requestRelayData,
            );
        } finally {
            // A token made for this request must not outlive it, even on failure.
            $this->revokeAuthorization(authorizationHandler: $authorizationHandler);
        }

        $durationMs = $this->calculateDuration(startTime: $startTime);

        $finalTransfer = array_pop($transfers);

        return new PendingRequestSendResult(
            response: $response,
            finalTransfer: $finalTransfer,
            redirectTransfers: $transfers,
            durationMs: $durationMs,
        );
    }

    /**
     * Collect the stats of every transfer of the request into the given list.
     *
     * @param  TransferStats[]  $transfers
     */
    private function recordTransfers(PendingRequest $pendingRequest, array &$transfers): PendingRequest
    {
        // Guzzle reports every transfer, so a followed redirect adds one per hop.
        return $pendingRequest->withOptions([
            'on_stats' => static function (TransferStats $transferStats) use (&$transfers): void {
                $transfers[] = $transferStats;
            },
        ]);
    }

    private function sendPendingRequest(PendingRequest $pendingRequest, RequestRelayData $requestRelayData): Response
    {
        $response = $pendingRequest->send(
            method: $requestRelayData->method,
            url: $requestRelayData->endpoint,
        );

        if (! $response->serverError()) {
            return $response;
        }

        if (! str_contains($response->body(), 'Sfdump = window.Sfdump')) {
            return $response;
        }

        return new DumpAndDieResponse($response->toPsrResponse());
    }

    private function revokeAuthorization(AuthorizationHandler $authorizationHandler): void
    {
        if (! $authorizationHandler instanceof RevokesAfterResponse) {
            return;
        }

        $authorizationHandler->revoke();
    }

    /**
     * Calculate the milliseconds elapsed since an hrtime() reading in nanoseconds, with 2 decimals.
     */
    private function calculateDuration(int $startTime): float
    {
        $durationMs = (hrtime(true) - $startTime) / self::NANOSECONDS_PER_MILLISECOND;

        return (float) number_format(
            num: $durationMs,
            decimals: 2,
            thousands_separator: '',
        );
    }
}
