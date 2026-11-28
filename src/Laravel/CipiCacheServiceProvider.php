<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel;

use Cipi\Cache\PageCache;
use Cipi\Cache\Runners\ApiRunner;
use Cipi\Cache\Runners\SudoRunner;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

final class CipiCacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/cipi-cache.php', 'cipi-cache');

        $this->app->singleton(PageCache::class, function ($app) {
            $config = (array) $app['config']->get('cipi-cache', []);
            $runner = ($config['driver'] ?? 'sudo') === 'api'
                ? new ApiRunner(
                    (string) ($config['api']['endpoint'] ?? ''),
                    (string) ($config['api']['token'] ?? ''),
                    null,
                    (int) ($config['api']['timeout'] ?? 30),
                    (array) ($config['api']['headers'] ?? []),
                )
                : new SudoRunner();
            $name = (string) ($config['app'] ?? '') !== '' ? (string) $config['app'] : PageCache::detectApp();
            $cache = new PageCache($name, $runner, (bool) ($config['enabled'] ?? true));

            return $cache->defer((bool) ($config['defer'] ?? true));
        });
        $this->app->singleton(CipiCache::class, fn ($app) => new CipiCache($app->make(PageCache::class)));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__ . '/../../config/cipi-cache.php' => config_path('cipi-cache.php')], 'cipi-cache');

        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('cipi.cache', Middleware\CacheResponse::class);
        $router->aliasMiddleware('cipi.nocache', Middleware\NeverCache::class);

        // cipi.cache marks a route; this makes its response cacheable once the
        // web group's middleware have added their cookies (they wrap the route's).
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        if (method_exists($kernel, 'prependMiddleware')) {
            $kernel->prependMiddleware(Middleware\FinalizeCacheResponse::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([Commands\PurgeCommand::class, Commands\CheckCommand::class]);
        }

        // What a request, a job or a command gathered is purged once, at its end.
        $this->app->terminating(function (): void {
            if ($this->app->resolved(PageCache::class)) {
                $cache = $this->app->make(PageCache::class);
                if ($cache->pending()) {
                    try {
                        $cache->flush();
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            }
        });
        if (class_exists(\Illuminate\Queue\Events\JobProcessed::class)) {
            $this->app['events']->listen([\Illuminate\Queue\Events\JobProcessed::class, \Illuminate\Queue\Events\JobFailed::class], function (): void {
                if ($this->app->resolved(PageCache::class) && ($cache = $this->app->make(PageCache::class))->pending()) {
                    try {
                        $cache->flush();
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }
    }
}
