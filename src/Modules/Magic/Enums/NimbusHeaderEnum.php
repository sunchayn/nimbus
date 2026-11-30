<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Magic\Enums;

/**
 * The Nimbus control headers exchanged with the target application on a relayed request.
 */
enum NimbusHeaderEnum: string
{
    case TransactionMode = 'X-Nimbus-Transaction-Mode';

    case Actor = 'X-Nimbus-Actor';

    case ResetRateLimiter = 'X-Nimbus-Reset-Limiter';

    case Sandbox = 'X-Nimbus-Sandbox';

    case TransactionSkipped = 'X-Nimbus-Transaction-Skipped';
}
