<?php

declare(strict_types=1);

namespace Cipi\Cache;

/**
 * A page as Cipi takes it:
 *
 *   /blog/hello-world/          that page, on every domain and alias of the app,
 *                               http and https, with its ?utm_… variants
 *   /blog/*                     every page whose path starts so
 *   https://www.example.com/x/  that page on that host only
 */
final class Page
{
    public const MAX_LENGTH = 2048;

    /** The page cleaned, or null when it is not one. */
    public static function normalize(string $page): ?string
    {
        $page = trim($page);
        if ($page === '') {
            return null;
        }
        $prefix = str_ends_with($page, '*');
        $page = rtrim($page, '*');
        $origin = '';
        if (preg_match('#^(https?)://([^/?\#]+)(.*)$#i', $page, $m)) {
            $host = strtolower($m[2]);
            if (! preg_match('/^[a-z0-9.-]{1,253}(:[0-9]{1,5})?$/', $host)) {
                return null;
            }
            $origin = strtolower($m[1]) . '://' . $host;
            $page = $m[3] === '' ? '/' : $m[3];
        }
        $page = (string) preg_replace('/[?#].*$/s', '', $page);
        if ($page === '' || $page[0] !== '/') {
            return null;
        }
        $page = (string) preg_replace_callback('#[^A-Za-z0-9._~%:@!,;=+/-]#', fn ($c) => rawurlencode($c[0]), $page);
        $page = (string) preg_replace('#/{2,}#', '/', $page);
        if (strlen($page) > self::MAX_LENGTH) {
            return null;
        }

        return $origin . $page . ($prefix ? '*' : '');
    }

    /** The page and everything under it. The home page is never one: that is every page. */
    public static function prefix(string $page): ?string
    {
        $page = self::normalize(rtrim($page, '*'));
        if ($page === null) {
            return null;
        }
        if ($page === '/' || preg_match('#^https?://[^/]+/$#', $page)) {
            return $page;
        }

        return $page . '*';
    }

    public static function validApp(string $app): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9]{2,31}$/', $app);
    }
}
