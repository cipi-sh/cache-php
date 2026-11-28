# Changelog

## [1.0.0] — 2026-11-28

First release.

- `PageCache`: `purge()` (paths, prefixes ending in `*`, URLs of the app), `purgeUnder()`, `clear()`, `defer()` and `flush()` (one call for everything a request asks), `check()`, `warm()` (ask pages again so they are cached), `cacheFor()` / `neverCache()` and their header arrays.
- Runners: `SudoRunner` — `sudo -n /usr/local/bin/cipi-cache-clear <app> <page>…` on the server, no shell, 500 pages per call; `ApiRunner` — `POST /api/apps/{app}/cache/purge` of the Cipi API, from anywhere, with Cloudflare Access headers if needed; `FakeRunner` for tests.
- Laravel: auto-discovered provider and `CipiCache` facade (`purgeRoute()`, `purgeRouteUnder()`), purges gathered per request, job or command and sent when it ends; middleware `cipi.cache[:seconds]` and `cipi.nocache`; the `PurgesPageCache` model trait; `cipi:cache:purge` and `cipi:cache:check`; `config/cipi-cache.php`.
