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
 * a session cookie and an XSRF-TOKEN cookie: nginx keeps neither. On a route
 * with this middleware, a successful GET of a visitor who sends no cookie
 * answers `Cache-Control: public, max-age=…` and sets no cookie, so it can be
 * kept. A visitor with a session (signed in, a cart) is never served from
 * the cache: nginx sees the cookie and passes the request to PHP.
 *
 * The `web` group's middleware wrap this one: StartSession and VerifyCsrfToken
 * add their cookies *after* it has run. So this one only marks the request,
 * and FinalizeCacheResponse — the outermost middleware, added by the service
 * provider — makes the response cacheable once everything else is done. It is
 * also done here, for a route that has no such group around it.
 *
 * Only on pages that are the same for every visitor and hold no form with a
 * CSRF token: a cached token is someone else's.
 */
final class CacheResponse
{
    /** The request attribute that carries the time to FinalizeCacheResponse. */
    public const ATTRIBUTE = 'cipi.cache.ttl';

    public function handle(Request $request, Closure $next, ?string $seconds = null): Response
    {
        $ttl = (int) ($seconds ?? config('cipi-cache.ttl', 600));
        $request->attributes->set(self::ATTRIBUTE, $ttl);

        /** @var Response $response */
        $response = $next($request);

        return self::apply($request, $response, $ttl);
    }

    /**
     * The response made cacheable, when it may be: a GET or HEAD, a 200 or a
     * 301, a visitor who sent no cookie at all. Otherwise it is left as it is.
     */
    public static function apply(Request $request, Response $response, int $ttl): Response
    {
        if ($ttl < 1
            || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || ! in_array($response->getStatusCode(), [200, 301], true)
            // The Cookie header as the browser sent it: EncryptCookies may have
            // dropped some from the request's bag by now.
            || trim((string) $request->headers->get('Cookie', '')) !== ''
            || $request->cookies->count() > 0) {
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
