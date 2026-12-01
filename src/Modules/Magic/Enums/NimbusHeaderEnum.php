<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Magic\Enums;

/**
 * The Nimbus control headers.
 * Most are exchanged with the target application on a relayed request.
 * The `Client` header is sent by a caller of the Nimbus API routes.
 */
enum NimbusHeaderEnum: string
{
    case TransactionMode = 'X-Nimbus-Transaction-Mode';

    case Actor = 'X-Nimbus-Actor';

    case ResetRateLimiter = 'X-Nimbus-Reset-Limiter';

    case Sandbox = 'X-Nimbus-Sandbox';

    case TransactionSkipped = 'X-Nimbus-Transaction-Skipped';

    case Client = 'X-Nimbus-Client';
}
