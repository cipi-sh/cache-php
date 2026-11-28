<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel\Middleware;

use Cipi\Cache\PageCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * cipi.cache[:seconds] — let nginx keep this route's page for everybody.
 *
 * Laravel marks every response `no-cache, private` and the `web` group sets
 * a session cookie: nginx keeps neither. On a route with this middleware a
 * successful GET of a visitor who has no cookie yet answers
 * `Cache-Control: public, max-age=…` and sets no cookie, so it can be kept.
 * A visitor with a session (signed in, a cart) is never served from the
 * cache: nginx sees the cookie and passes the request to PHP.
 *
 * Only on pages that are the same for every visitor and hold no form with a
 * CSRF token: a cached token is someone else's.
 */
final class CacheResponse
{
    public function handle(Request $request, Closure $next, ?string $seconds = null): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $ttl = (int) ($seconds ?? config('cipi-cache.ttl', 600));
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || ! in_array($response->getStatusCode(), [200, 301], true)
            || $request->cookies->count() > 0
            || $ttl < 1) {
            return $response;
        }

        foreach ($response->headers->getCookies() as $cookie) {
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
        $response->headers->remove('Set-Cookie');
        foreach (PageCache::cacheHeaders(min($ttl, 2592000)) as $k => $v) {
            $response->headers->set($k, $v);
        }

        return $response;
    }
}
