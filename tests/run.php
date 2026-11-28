<?php
/**
 * The package's tests, with nothing installed: php tests/run.php
 * (the Laravel integration is linted here and exercised in a Laravel app).
 */

declare(strict_types=1);

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Cipi\\Cache\\')) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen('Cipi\\Cache\\'))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Cipi\Cache\Page;
use Cipi\Cache\PageCache;
use Cipi\Cache\PurgeFailed;
use Cipi\Cache\Result;
use Cipi\Cache\Runners\ApiRunner;
use Cipi\Cache\Runners\FakeRunner;
use Cipi\Cache\Runners\SudoRunner;

$pass = 0;
$fail = 0;
$ok = function (bool $cond, string $what) use (&$pass, &$fail): void {
    $cond ? $pass++ : $fail++;
    echo ($cond ? '  OK: ' : '  FAIL: ') . $what . "\n";
};
$throws = function (callable $f, string $class): bool {
    try {
        $f();
    } catch (\Throwable $e) {
        return $e instanceof $class;
    }

    return false;
};

echo "--- pages\n";
$ok(Page::normalize('/blog/x/?utm_source=nl#top') === '/blog/x/' && Page::normalize('/a//b') === '/a/b' && Page::normalize('/news/**') === '/news/*', 'a query, a fragment, doubled slashes and stars go');
$ok(Page::normalize('/caffè/') === '/caff%C3%A8/' && Page::normalize('/caff%C3%A8/') === '/caff%C3%A8/', 'encoded as a browser would, once');
$ok(Page::normalize('HTTPS://WWW.Example.com/X/') === 'https://www.example.com/X/' && Page::normalize('https://example.com') === 'https://example.com/', 'a URL: scheme and host in lower case');
$ok(Page::normalize('') === null && Page::normalize('x') === null && Page::normalize('https://bad host/x') === null && Page::normalize('/' . str_repeat('a', 2100)) === null, 'not a page: empty, relative, a bad host, too long');
$ok(Page::prefix('/blog/') === '/blog/*' && Page::prefix('/') === '/' && Page::prefix('https://example.com/') === 'https://example.com/', 'under a page: a prefix — never the home page (that is every page)');
$ok(Page::validApp('blog') && ! Page::validApp('www-data') && ! Page::validApp('ab') && ! Page::validApp('Blog'), 'a Cipi app name');

echo "--- purging\n";
$fake = new FakeRunner();
$cache = new PageCache('blog', $fake);
$r = $cache->purge('/b/', ['/a/', '/b/']);
$ok($fake->purged === [['app' => 'blog', 'pages' => ['/a/', '/b/']]] && $r->ok && ! $r->everything, 'purge: at once, each page once');
$ok($throws(fn () => $cache->purge('/ok/', 'nope'), \InvalidArgumentException::class) && count($fake->purged) === 1, 'a page that is not one: refused, and nothing is purged');
$cache->clear();
$ok($fake->cleared(), 'clear: every page (no page named)');
$ok($throws(fn () => new PageCache('www-data', $fake), \InvalidArgumentException::class), 'a user that is not an app name is refused when made');

$fake = new FakeRunner();
$cache = (new PageCache('blog', $fake))->defer();
$cache->purge('/blog/hello/');
$cache->purgeUnder('/blog/');
$cache->purge('/about/');
$ok($fake->purged === [] && $cache->pending() && $cache->pendingPages() === ['/about/', '/blog/*', '/blog/hello/'], 'deferred: gathered, nothing purged yet');
$cache->flush();
$ok($fake->purged === [['app' => 'blog', 'pages' => ['/about/', '/blog/*']]], 'flush: once, and a page under a prefix also asked for goes');
$ok(! $cache->pending() && $cache->flush()->files === 0 && count($fake->purged) === 1, 'nothing gathered: nothing runs');
$cache->purge('/x/');
$cache->clear();
$cache->flush();
$ok($fake->purged[1]['pages'] === [], 'clear in a deferred request takes the pages with it');
for ($i = 0; $i < 1600; $i++) {
    $cache->purge("/p{$i}/");
}
$cache->flush();
$ok(end($fake->purged)['pages'] === [], 'past 1500 pages: one clear of everything');

$off = (new PageCache('blog', $fake))->enabled(false);
$n = count($fake->purged);
$r = $off->purge('/x/');
$ok(count($fake->purged) === $n && $r->ok && str_contains($r->output, 'off'), 'off: nothing reaches Cipi, and it says so');

$ok($throws(fn () => (new PageCache('blog', new FakeRunner(false)))->purge('/x/'), PurgeFailed::class), 'a purge Cipi refused is a PurgeFailed, with its result');

echo "--- sudo\n";
$ran = [];
$exec = function (array $argv) use (&$ran): array {
    $ran[] = $argv;

    return [0, "Page cache of 'blog': 3 file(s) purged for " . (count($argv) - 4) . ' page(s)'];
};
$r = (new PageCache('blog', new SudoRunner($exec)))->purge('/a/', '/b/*');
$ok($ran === [['sudo', '-n', '/usr/local/bin/cipi-cache-clear', 'blog', '/a/', '/b/*']] && $r->files === 3, 'sudo -n cipi-cache-clear <app> <page>…, as an argv: no shell; the files counted');
$ran = [];
$big = new SudoRunner($exec);
$r = $big->purge('blog', array_map(fn ($i) => "/p{$i}/", range(1, 1100)));
$ok(count($ran) === 3 && count($ran[0]) === 504 && $r->files === 9, '1100 pages: three calls, the files added up');
$ran = [];
$r = (new SudoRunner($exec))->purge('blog', []);
$ok($ran === [['sudo', '-n', '/usr/local/bin/cipi-cache-clear', 'blog']] && $r->everything, 'no page: every page');
$r = (new SudoRunner(fn ($a) => [1, 'sudo: a password is required']))->purge('blog', ['/x/']);
$ok(! $r->ok && $r->output === 'sudo: a password is required' && $r->files === null, 'sudo refusing: not ok, with its words');
$ok(Result::filesIn("Page cache of 'blog' emptied — 12 page(s)") === 12 && Result::filesIn("The page cache of 'blog' is off — nothing to empty") === 0 && Result::filesIn('?') === null, 'what the helper prints, read');

echo "--- the API\n";
$calls = [];
$http = function (string $m, string $u, array $h, string $b) use (&$calls): array {
    $calls[] = [$m, $u, $h, $b];
    if (str_ends_with($u, '/clear')) {
        return [200, '{"data":{"enabled":true,"cleared":40}}'];
    }

    return [200, '{"data":{"app":"blog","enabled":true,"purged":' . count(json_decode($b, true)['paths']) . '}}'];
};
$api = new ApiRunner('https://cipi.example.com/', 'tok', $http, 30, ['CF-Access-Client-Id' => 'id']);
$r = $api->purge('blog', ['/a/', '/b/*']);
$ok($calls[0][1] === 'https://cipi.example.com/api/apps/blog/cache/purge' && $calls[0][3] === '{"paths":["/a/","/b/*"]}' && $calls[0][2]['Authorization'] === 'Bearer tok' && $calls[0][2]['CF-Access-Client-Id'] === 'id' && $r->files === 2, 'POST /api/apps/{app}/cache/purge with the token (and Access headers), the files counted');
$r = $api->purge('blog', []);
$ok(end($calls)[1] === 'https://cipi.example.com/api/apps/blog/cache/clear' && $r->everything && $r->files === 40, 'every page: POST …/cache/clear');
$calls = [];
$api->purge('blog', array_map(fn ($i) => "/p{$i}/", range(1, 600)));
$ok(count($calls) === 2, '600 pages: two calls');
$r = (new ApiRunner('https://x', 't', fn () => [422, '{"error":"Not a page of \'blog\': https://evil/x"}']))->purge('blog', ['https://evil/x']);
$ok(! $r->ok && $r->output === "HTTP 422: Not a page of 'blog': https://evil/x", 'a refusal: the API\'s own words');
$r = (new ApiRunner('https://x', 't', fn () => [0, 'no answer from x']))->purge('blog', ['/a/']);
$ok(! $r->ok && str_contains($r->output, 'no answer'), 'no answer: said');

echo "--- headers and warming\n";
$ok(PageCache::cacheHeaders(600) === ['Cache-Control' => 'public, max-age=600'] && PageCache::noCacheHeaders()['Cache-Control'] === 'private, no-store, max-age=0', 'cacheable for a time, or never');
$ok($throws(fn () => PageCache::cacheHeaders(0), \InvalidArgumentException::class) && $throws(fn () => PageCache::cacheHeaders(2592001), \InvalidArgumentException::class), 'a time from a second to thirty days');
$got = [];
$warm = PageCache::warm(['https://blog.example.com/', 'https://blog.example.com/x/'], 5, function (string $u) use (&$got): int { $got[] = $u; return 200; });
$ok($warm === ['https://blog.example.com/' => 200, 'https://blog.example.com/x/' => 200] && count($got) === 2, 'warm: each URL asked for once');
$ok($throws(fn () => PageCache::warm(['/x/']), \InvalidArgumentException::class) && $throws(fn () => PageCache::warm(['https://x/a/*']), \InvalidArgumentException::class), 'warm takes whole URLs, not paths or prefixes');

echo "--- the Laravel files parse\n";
foreach (glob(__DIR__ . '/../src/Laravel/{,*/}*.php', GLOB_BRACE) as $f) {
    exec('php -l ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    $ok($code === 0, 'php -l ' . basename(dirname($f)) . '/' . basename($f));
}

echo "\n=== {$pass} passed, {$fail} failed ===\n";
exit($fail === 0 ? 0 : 1);
