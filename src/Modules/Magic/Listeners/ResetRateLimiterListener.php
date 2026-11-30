<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Magic\Listeners;

use Illuminate\Cache\RateLimiter;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Sunchayn\Nimbus\Modules\Magic\Middleware\ResettingThrottleRequests;

class ResetRateLimiterListener
{
    public function handle(RouteMatched $routeMatched): void
    {
        if ($routeMatched->request->header(NimbusHeaderEnum::ResetRateLimiter->value) !== '1') {
            return;
        }

        // The route middleware is resolved after this event, so it receives the resetting version.
        app()->bind(
            ThrottleRequests::class,
            fn ($app): ResettingThrottleRequests => new ResettingThrottleRequests($app->make(RateLimiter::class)),
        );
    }
}
