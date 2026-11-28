<?php

declare(strict_types=1);

namespace Cipi\Cache\Runners;

use Cipi\Cache\Result;
use Cipi\Cache\Runner;

/** For tests: records each purge, purges nothing. */
final class FakeRunner implements Runner
{
    /** @var list<array{app: string, pages: list<string>}> */
    public array $purged = [];

    public function __construct(private bool $ok = true) {}

    public function purge(string $app, array $pages): Result
    {
        $this->purged[] = ['app' => $app, 'pages' => $pages];

        return new Result($this->ok, $pages === [], $pages, $this->ok ? count($pages) : null, $this->ok ? 'faked' : 'failed (fake)');
    }

    /** @return list<string> every page purged, in order */
    public function pages(): array
    {
        return array_merge(...array_map(fn ($p) => $p['pages'], $this->purged)) ?: [];
    }

    public function cleared(): bool
    {
        foreach ($this->purged as $p) {
            if ($p['pages'] === []) {
                return true;
            }
        }

        return false;
    }
}
