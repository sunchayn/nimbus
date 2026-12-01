<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Http\Api\Routes\Controllers;

use Illuminate\Http\Response;
use Sunchayn\Nimbus\Http\Api\Routes\Requests\IgnoreRouteRequest;
use Sunchayn\Nimbus\Modules\Routes\Actions\IgnoreRouteErrorAction;

class IgnoreRouteController
{
    public function __construct(
        private readonly IgnoreRouteErrorAction $ignoreRouteErrorAction,
    ) {}

    public function __invoke(IgnoreRouteRequest $ignoreRouteRequest): Response
    {
        $this->ignoreRouteErrorAction->execute(
            ignoreData: (string) $ignoreRouteRequest->validated('ignore'),
        );

        return response()->noContent();
    }
}
