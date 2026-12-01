<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\DataTransferObjects;

use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\Response;

/**
 * The outcome of sending a pending request, with the transfers Guzzle reported and the duration.
 */
class PendingRequestSendResult
{
    /**
     * @param  TransferStats[]  $redirectTransfers  Transfers that came before the final one, in order.
     */
    public function __construct(
        public readonly Response $response,
        public readonly ?TransferStats $finalTransfer,
        public readonly array $redirectTransfers,
        public readonly float $durationMs,
    ) {}
}
