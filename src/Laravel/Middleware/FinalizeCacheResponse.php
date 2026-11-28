<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The outermost middleware (the service provider puts it first): on a route
 * marked with cipi.cache, it makes the response cacheable after the session,
 * CSRF and queued-cookie middleware have added their cookies — which they do
 * after cipi.cache itself has run. Every other response goes through as it is.
 */
final class FinalizeCacheResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $ttl = $request->attributes->get(CacheResponse::ATTRIBUTE);

        return is_int($ttl) ? CacheResponse::apply($request, $response, $ttl) : $response;
    }
}
