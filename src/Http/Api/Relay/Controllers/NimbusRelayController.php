<?php

namespace Sunchayn\Nimbus\Http\Api\Relay\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Sunchayn\Nimbus\Http\Api\Relay\Requests\NimbusRelayRequest;
use Sunchayn\Nimbus\Http\Api\Relay\Resources\RelayResponseResource;
use Sunchayn\Nimbus\Modules\Doctor\Services\SingleThreadedServerDetector;
use Sunchayn\Nimbus\Modules\Relay\Actions\RequestRelayAction;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Exceptions\InvalidAuthorizationValueException;

/**
 * Relays the Execution of HTTP requests with authorization and returns structured response data.
 *
 *  A relay endpoint is needed to access HTTP Only cookies,
 *  and deal with Laravel specific details for response/request life-cycle.
 */
class NimbusRelayController
{
    /**
     * @throws ConnectionException
     */
    public function __invoke(
        NimbusRelayRequest $nimbusRelayRequest,
        RequestRelayAction $requestRelayAction,
        SingleThreadedServerDetector $singleThreadedServerDetector,
    ): JsonResource|JsonResponse {
        try {
            $relayedRequestResponseData = $requestRelayAction
                ->execute(
                    $nimbusRelayRequest->toRequestRelayData(),
                );
        } catch (InvalidAuthorizationValueException $invalidAuthorizationValueException) {
            // The user chose a value that cannot authorize the request, so it is an input error.
            return response()->json(['message' => $invalidAuthorizationValueException->getMessage()], 422);
        } catch (ConnectionException $connectionException) {
            $endpoint = (string) $nimbusRelayRequest->input('endpoint');

            // A relay to the page's own host and port that times out is a single threaded server.
            if (
                str_contains($connectionException->getMessage(), 'cURL error 28')
                && $singleThreadedServerDetector->isSameHostAndPort($endpoint, $nimbusRelayRequest->getSchemeAndHttpHost())
            ) {
                return response()->json([
                    'message' => sprintf(
                        'The request timed out. Nimbus and the target run on the same single threaded server. Set `base_url` to %s in config/nimbus.php. See %s',
                        $singleThreadedServerDetector->suggestBaseUrl($endpoint),
                        SingleThreadedServerDetector::GUIDE_URL,
                    ),
                ], 500);
            }

            // The trace holds server paths, so it is only shown while debugging outside production.
            if (config('app.debug') && ! app()->isProduction()) {
                throw $connectionException;
            }

            return response()->json(['message' => $connectionException->getMessage()], 500);
        }

        return RelayResponseResource::make($relayedRequestResponseData);
    }
}
