<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\Actions;

use Carbon\CarbonImmutable;
use GuzzleHttp\TransferStats;
use Illuminate\Container\Container;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Sunchayn\Nimbus\Modules\Magic\Actions\PullInsightAction;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\InsightData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\DownloadResponseBodyData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PendingRequestSendResult;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PrintableResponseBodyData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RedirectHopData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RelayedRequestResponseData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\ResponseCookieData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\SentRequestData;
use Sunchayn\Nimbus\Modules\Relay\Services\PendingRequest\PendingRequestFactory;
use Sunchayn\Nimbus\Modules\Relay\ValueObjects\StatusCode;

/** @final */
class RequestRelayAction
{
    public function __construct(
        private readonly Container $container,
        private readonly PendingRequestFactory $pendingRequestFactory,
        private readonly SendPendingRequestAction $sendPendingRequestAction,
        private readonly PullInsightAction $pullInsightAction,
    ) {}

    public function execute(RequestRelayData $requestRelayData): RelayedRequestResponseData
    {
        $insightId = $this->resolveInsightId(isCurrentHost: $requestRelayData->isCurrentHost);

        $pendingRequest = $this
            ->pendingRequestFactory
            ->create(
                requestRelayData: $requestRelayData,
                insightId: $insightId,
            );

        $sendResult = $this
            ->sendPendingRequestAction
            ->execute(
                pendingRequest: $pendingRequest,
                requestRelayData: $requestRelayData,
            );

        return $this->buildResponseData(
            requestRelayData: $requestRelayData,
            sendResult: $sendResult,
            insightId: $insightId,
        );
    }

    private function resolveInsightId(bool $isCurrentHost): ?string
    {
        // Other hosts do not run Nimbus, so only the current host has insights.
        if (! $isCurrentHost) {
            return null;
        }

        return PullInsightAction::newId();
    }

    private function buildResponseData(
        RequestRelayData $requestRelayData,
        PendingRequestSendResult $sendResult,
        ?string $insightId,
    ): RelayedRequestResponseData {
        $response = $sendResult->response;

        $download = DownloadResponseBodyData::tryFromResponse(
            response: $response,
            endpoint: $requestRelayData->endpoint,
        );

        $statusCode = new StatusCode($response->status());

        $body = $this->buildPrintableBody(
            response: $response,
            download: $download,
        );

        $setCookieHeaders = $response->toPsrResponse()->getHeader('Set-Cookie');

        $cookies = $this->parseCookies(
            setCookieHeaders: $setCookieHeaders,
            decrypt: $requestRelayData->isCurrentHost,
        );

        $sentRequest = $this->describeSentRequest(finalTransfer: $sendResult->finalTransfer);

        $insight = $this->pullInsight(insightId: $insightId);

        $redirectHops = $this->listRedirectHops(transfers: $sendResult->redirectTransfers);

        return new RelayedRequestResponseData(
            statusCode: $statusCode->value,
            statusText: $statusCode->toText(),
            body: $body,
            headers: $response->headers(),
            durationMs: $sendResult->durationMs,
            timestamp: CarbonImmutable::now()->getTimestamp(),
            cookies: $cookies,
            download: $download,
            sent: $sentRequest,
            insight: $insight,
            redirects: $redirectHops,
        );
    }

    private function buildPrintableBody(Response $response, ?DownloadResponseBodyData $download): PrintableResponseBodyData
    {
        // The raw bytes of a download are forwarded separately and never printed.
        if ($download instanceof DownloadResponseBodyData) {
            return new PrintableResponseBodyData('');
        }

        return PrintableResponseBodyData::fromResponse($response);
    }

    /**
     * @param  string[]  $setCookieHeaders
     * @param  bool  $decrypt  Decryption relies on the host app key, so it only applies to the current host.
     * @return ResponseCookieData[]
     */
    private function parseCookies(array $setCookieHeaders, bool $decrypt): array
    {
        return Arr::map(
            $setCookieHeaders,
            function (string $setCookieHeader) use ($decrypt): ResponseCookieData {
                $encrypter = $this->container->get('encrypter');

                return ResponseCookieData::fromSetCookie(
                    setCookieHeader: $setCookieHeader,
                    encryptionKey: $encrypter->getKey(),
                    decrypt: $decrypt,
                );
            },
        );
    }

    private function describeSentRequest(?TransferStats $finalTransfer): ?SentRequestData
    {
        if (! $finalTransfer instanceof TransferStats) {
            return null;
        }

        return SentRequestData::fromPsrRequest($finalTransfer->getRequest());
    }

    private function pullInsight(?string $insightId): ?InsightData
    {
        if ($insightId === null) {
            return null;
        }

        return $this->pullInsightAction->execute($insightId);
    }

    /**
     * @param  TransferStats[]  $transfers
     * @return RedirectHopData[]
     */
    private function listRedirectHops(array $transfers): array
    {
        return collect($transfers)
            ->map(static fn (TransferStats $transfer): ?RedirectHopData => RedirectHopData::tryFromTransfer($transfer))
            ->filter()
            ->values()
            ->all();
    }
}
