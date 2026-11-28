<?php

declare(strict_types=1);

namespace Cipi\Cache;

use Cipi\Cache\Runners\SudoRunner;

/**
 * Cipi's nginx page cache, from the app it caches.
 *
 *   $cache = PageCache::forThisApp();               // the app PHP runs as, on its Cipi server
 *   $cache->purge('/blog/hello-world/', '/blog/*'); // those pages, now
 *   $cache->clear();                                // every page
 *
 *   $cache->defer()->purge('/blog/hello-world/');   // gathered, and purged once…
 *   $cache->flush();                                // …here, or when the script ends
 *
 *   PageCache::cacheFor(600);                       // this response may be kept 10 minutes
 *   PageCache::neverCache();                        // this one never
 *
 * A page is a path (every domain of the app, http and https, with its
 * ?utm_… variants), a prefix ending in * (every page under it), or a URL on
 * one of the app's domains (that host only).
 */
final class PageCache
{
    /** Past this, one clear of everything is cheaper and as correct. */
    public const CLEAR_ABOVE = 1500;

    private bool $deferred = false;

    /** @var array<string, true> */
    private array $pending = [];

    private bool $pendingAll = false;

    private bool $shutdownRegistered = false;

    private ?Result $last = null;

    public function __construct(private string $app, private ?Runner $runner = null, private bool $enabled = true)
    {
        if (! Page::validApp($app)) {
            throw new \InvalidArgumentException("Not a Cipi app name: '{$app}' (lowercase letters and digits, 3 to 32)");
        }
        $this->runner ??= new SudoRunner();
    }

    /** The app PHP runs as: on Cipi, the Linux user is the app's name. CIPI_CACHE_APP says otherwise. */
    public static function forThisApp(?Runner $runner = null): self
    {
        return new self(self::detectApp(), $runner);
    }

    public static function detectApp(): string
    {
        $env = getenv('CIPI_CACHE_APP');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $info = posix_getpwuid(posix_geteuid());
            if (is_array($info) && isset($info['name'])) {
                return (string) $info['name'];
            }
        }

        return (string) get_current_user();
    }

    public function app(): string
    {
        return $this->app;
    }

    /** Purges nothing while off — in tests, or on a machine that is not the server. */
    public function enabled(bool $enabled = true): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    /**
     * Gather what is asked for and purge it once: at flush(), or when the
     * script ends. A request that changes ten things makes one call.
     */
    public function defer(bool $defer = true): self
    {
        $this->deferred = $defer;
        if ($defer && ! $this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function(function (): void {
                if ($this->pending()) {
                    $this->flush();
                }
            });
        }

        return $this;
    }

    /**
     * Those pages: paths, prefixes (/x/*) or URLs of the app. A page that is
     * not one is an InvalidArgumentException, before anything is purged.
     *
     * @param  string|iterable<string>  ...$pages
     */
    public function purge(string|iterable ...$pages): Result
    {
        foreach ($this->expand($pages) as $page) {
            $clean = Page::normalize($page);
            if ($clean === null) {
                throw new \InvalidArgumentException("Not a page: '{$page}' — a path (/x/), a prefix (/x/*) or a URL of the app");
            }
            $this->pending[$clean] = true;
        }

        return $this->deferred ? Result::nothing() : $this->flush();
    }

    /**
     * Every page under each one: /blog/ is /blog/*. The home page stays the
     * home page (as a prefix it would be every page).
     *
     * @param  string|iterable<string>  ...$pages
     */
    public function purgeUnder(string|iterable ...$pages): Result
    {
        $prefixes = [];
        foreach ($this->expand($pages) as $page) {
            $p = Page::prefix($page);
            if ($p === null) {
                throw new \InvalidArgumentException("Not a page: '{$page}'");
            }
            $prefixes[] = $p;
        }

        return $this->purge($prefixes);
    }

    /** Every page of the app. */
    public function clear(): Result
    {
        $this->pendingAll = true;

        return $this->deferred ? Result::nothing() : $this->flush();
    }

    public function pending(): bool
    {
        return $this->pendingAll || $this->pending !== [];
    }

    /** @return list<string> what a flush would purge (empty with clear() pending) */
    public function pendingPages(): array
    {
        $pages = array_keys($this->pending);
        sort($pages);

        return $this->pendingAll ? [] : $pages;
    }

    /** Purges what was gathered, once. Throws PurgeFailed when Cipi refused or was not reached. */
    public function flush(): Result
    {
        $pages = self::reduce(array_keys($this->pending));
        $all = $this->pendingAll || count($pages) > self::CLEAR_ABOVE;
        $this->pending = [];
        $this->pendingAll = false;
        if (! $all && $pages === []) {
            return $this->last = Result::nothing();
        }
        if (! $this->enabled) {
            return $this->last = new Result(true, $all, $all ? [] : $pages, 0, 'Not purged: the page cache client is off');
        }

        $result = $this->runner->purge($this->app, $all ? [] : $pages);
        $this->last = $result;
        if (! $result->ok) {
            throw new PurgeFailed('The page cache could not be purged: ' . $result->output, $result);
        }

        return $result;
    }

    /** What the last purge did. */
    public function last(): ?Result
    {
        return $this->last;
    }

    /** Whether Cipi answers: a purge of a page that does not exist deletes nothing. */
    public function check(): Result
    {
        $runner = $this->runner;

        return $runner->purge($this->app, ['/cipi-cache-check/']);
    }

    /**
     * Request the pages again, so they are cached before a visitor asks:
     * after a purge, for the pages that matter most. URLs, not prefixes.
     *
     * @param  iterable<string>  $urls
     * @return array<string, int> url → HTTP status (0: no answer)
     */
    public static function warm(iterable $urls, int $timeout = 10, ?callable $get = null): array
    {
        $get ??= function (string $url) use ($timeout): int {
            $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $timeout, 'ignore_errors' => true, 'header' => "User-Agent: cipi-cache-warm\r\n"]]);
            $body = @file_get_contents($url, false, $ctx);
            if ($body === false) {
                return 0;
            }
            $status = 0;
            foreach ($http_response_header ?? [] as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $status = (int) $m[1];
                }
            }

            return $status;
        };
        $out = [];
        foreach ($urls as $url) {
            $url = (string) $url;
            if (! preg_match('#^https?://#i', $url) || str_contains($url, '*')) {
                throw new \InvalidArgumentException("warm() takes whole URLs, not '{$url}'");
            }
            $out[$url] = $get($url);
        }

        return $out;
    }

    // ── for the response being sent ──────────────────────────────

    /**
     * Headers that let nginx keep this response for $seconds: public, with
     * the time. A response that sets a cookie is never kept, whatever it says.
     *
     * @return array<string, string>
     */
    public static function cacheHeaders(int $seconds): array
    {
        if ($seconds < 1 || $seconds > 2592000) {
            throw new \InvalidArgumentException('A time from 1 second to 30 days');
        }

        return ['Cache-Control' => "public, max-age={$seconds}"];
    }

    /** @return array<string, string> headers that keep this response out of every cache */
    public static function noCacheHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0'];
    }

    /** Plain PHP: send cacheHeaders() now, before any output. */
    public static function cacheFor(int $seconds): void
    {
        foreach (self::cacheHeaders($seconds) as $k => $v) {
            header("{$k}: {$v}");
        }
    }

    /** Plain PHP: send noCacheHeaders() now. */
    public static function neverCache(): void
    {
        foreach (self::noCacheHeaders() as $k => $v) {
            header("{$k}: {$v}");
        }
    }

    // ──────────────────────────────────────────────────────────────

    /**
     * Each page once; a page under a prefix that is also asked for goes
     * (the prefix takes it).
     *
     * @param  list<string>  $pages
     * @return list<string>
     */
    public static function reduce(array $pages): array
    {
        $pages = array_values(array_unique($pages));
        $prefixes = array_map(fn ($p) => rtrim($p, '*'), array_filter($pages, fn ($p) => str_ends_with($p, '*')));
        $out = array_values(array_filter($pages, function ($p) use ($prefixes) {
            foreach ($prefixes as $pre) {
                if (rtrim($p, '*') !== $pre && str_starts_with($p, $pre)) {
                    return false;
                }
            }

            return true;
        }));
        sort($out);

        return $out;
    }

    /**
     * @param  array<int, string|iterable<string>>  $pages
     * @return list<string>
     */
    private function expand(array $pages): array
    {
        $out = [];
        foreach ($pages as $p) {
            if (is_string($p)) {
                $out[] = $p;
            } else {
                foreach ($p as $q) {
                    $out[] = (string) $q;
                }
            }
        }

        return $out;
    }
}
