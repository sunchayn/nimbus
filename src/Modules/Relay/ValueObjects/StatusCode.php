<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\ValueObjects;

use Sunchayn\Nimbus\Modules\Relay\Responses\DumpAndDieResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The status code of a relayed response, including the codes that are specific to Laravel and Nimbus.
 */
readonly class StatusCode
{
    public const NON_STANDARD_STATUS_CODES = [
        419 => 'Page Expired',
        DumpAndDieResponse::DUMP_AND_DIE_STATUS_CODE => 'dd()',
    ];

    public function __construct(public int $value) {}

    public function toText(): string
    {
        $statusCodeToTextMapping = Response::$statusTexts + self::NON_STANDARD_STATUS_CODES;

        return $statusCodeToTextMapping[$this->value] ?? 'Non-standard Status Code.';
    }
}
