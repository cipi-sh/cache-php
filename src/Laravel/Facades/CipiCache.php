<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Cipi\Cache\Result purge(string|iterable ...$pages)
 * @method static \Cipi\Cache\Result purgeUnder(string|iterable ...$pages)
 * @method static \Cipi\Cache\Result purgeRoute(string $name, mixed $parameters = [])
 * @method static \Cipi\Cache\Result purgeRouteUnder(string $name, mixed $parameters = [])
 * @method static \Cipi\Cache\Result clear()
 * @method static \Cipi\Cache\Result flush()
 * @method static \Cipi\Cache\Result check()
 * @method static bool pending()
 * @method static list<string> pendingPages()
 * @method static \Cipi\Cache\Result|null last()
 * @method static string app()
 * @method static \Cipi\Cache\PageCache cache()
 *
 * @see \Cipi\Cache\Laravel\CipiCache
 */
final class CipiCache extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Cipi\Cache\Laravel\CipiCache::class;
    }
}
