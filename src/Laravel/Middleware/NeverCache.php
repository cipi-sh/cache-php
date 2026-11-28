<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel\Middleware;

use Cipi\Cache\PageCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** cipi.nocache — this route's responses are never kept, by nginx or anything else. */
final class NeverCache
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        foreach (PageCache::noCacheHeaders() as $k => $v) {
            $response->headers->set($k, $v);
        }

        return $response;
    }
}
