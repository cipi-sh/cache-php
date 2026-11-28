<?php

declare(strict_types=1);

namespace Cipi\Cache;

/**
 * How a purge reaches Cipi: the app's own sudo helper on the server
 * (SudoRunner, the default), Cipi's REST API from anywhere (ApiRunner), or a
 * stand-in for tests (FakeRunner).
 */
interface Runner
{
    /**
     * Purges those pages of the app — every page when the list is empty.
     *
     * @param  list<string>  $pages  normalized: /path/, /prefix/*, https://host/path/
     */
    public function purge(string $app, array $pages): Result;
}
