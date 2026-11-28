<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel;

use Cipi\Cache\PageCache;
use Cipi\Cache\Result;

/**
 * PageCache, with Laravel's routes and URLs:
 *
 *   CipiCache::purge('/blog/hello-world/');
 *   CipiCache::purgeRoute('posts.show', $post);           // that page
 *   CipiCache::purgeRouteUnder('posts.index');            // that page and its pagination
 *   CipiCache::clear();
 *
 * @mixin PageCache
 */
final class CipiCache
{
    public function __construct(private PageCache $cache) {}

    public function cache(): PageCache
    {
        return $this->cache;
    }

    /** @param  mixed  $parameters  as route() takes them */
    public function purgeRoute(string $name, mixed $parameters = []): Result
    {
        return $this->cache->purge(self::routePath($name, $parameters));
    }

    /** @param  mixed  $parameters */
    public function purgeRouteUnder(string $name, mixed $parameters = []): Result
    {
        return $this->cache->purgeUnder(self::routePath($name, $parameters));
    }

    /** The path of a named route, as the cache keys it. */
    public static function routePath(string $name, mixed $parameters = []): string
    {
        $path = (string) parse_url(route($name, $parameters, false), PHP_URL_PATH);

        return $path === '' ? '/' : $path;
    }

    /** @param  array<int, mixed>  $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->cache->{$method}(...$arguments);
    }
}
