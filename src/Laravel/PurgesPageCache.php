<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel;

/**
 * For an Eloquent model whose pages are cached: when it is saved or deleted,
 * the pages it is on are purged — with everything else of the request, once,
 * at its end.
 *
 *   class Post extends Model
 *   {
 *       use PurgesPageCache;
 *
 *       public function cachedPages(): array
 *       {
 *           return [
 *               route('posts.show', $this, false),        // its page
 *               '/blog/*',                                // the listing and its pagination
 *               '/',
 *           ];
 *       }
 *   }
 */
trait PurgesPageCache
{
    /** @return list<string> paths, prefixes (/x/*) or URLs of the app */
    abstract public function cachedPages(): array;

    public static function bootPurgesPageCache(): void
    {
        // A page that is not one is reported, never thrown: the model is saved
        // by then, and a save must not fail over its cache.
        $purge = static function (array $pages): void {
            try {
                app(CipiCache::class)->cache()->purge($pages);
            } catch (\Throwable $e) {
                report($e);
            }
        };
        static::saved(fn ($model) => $purge($model->cachedPages()));
        static::deleted(fn ($model) => $purge($model->cachedPages()));
        // Where it was before a change of slug: the old page goes too.
        static::updating(function ($model) use ($purge): void {
            $old = clone $model;
            $old->setRawAttributes($model->getRawOriginal());
            $purge($old->cachedPages());
        });
    }
}
