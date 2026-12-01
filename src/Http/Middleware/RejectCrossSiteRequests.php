<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunchayn\Nimbus\Modules\Magic\Enums\NimbusHeaderEnum;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops a page on another origin from calling the Nimbus API routes through the browser of the user.
 * A browser never lets a cross-origin form add the `X-Nimbus-Client` header, so a call without it is refused.
 * The fetch metadata and the origin are checked too, for the clients that send them.
 */
class RejectCrossSiteRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isCrossSite(request: $request) || ! $request->headers->has(NimbusHeaderEnum::Client->value)) {
            abort(403, 'The request was not sent by the Nimbus client.');
        }

        return $next($request);
    }

    private function isCrossSite(Request $request): bool
    {
        if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return true;
        }

        $origin = $request->headers->get('Origin');

        if ($origin === null) {
            return false;
        }

        $originHost = parse_url($origin, PHP_URL_HOST);
        $originPort = parse_url($origin, PHP_URL_PORT);

        if (! is_string($originHost)) {
            return true;
        }

        $originAuthority = $originPort === null ? $originHost : $originHost.':'.$originPort;

        return strtolower($originAuthority) !== strtolower($request->getHttpHost());
    }
}
