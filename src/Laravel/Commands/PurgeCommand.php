<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel\Commands;

use Cipi\Cache\Laravel\CipiCache;
use Cipi\Cache\PurgeFailed;
use Illuminate\Console\Command;

final class PurgeCommand extends Command
{
    protected $signature = 'cipi:cache:purge
        {pages?* : Paths (/blog/post/), prefixes (/blog/*) or URLs of the app}
        {--route=* : A named route without parameters (posts.index)}
        {--all : Every page}';

    protected $description = "Purge pages of Cipi's nginx page cache";

    public function handle(CipiCache $cipi): int
    {
        $cache = $cipi->cache()->defer();
        try {
            if ($this->option('all')) {
                $cache->clear();
            }
            foreach ((array) $this->option('route') as $route) {
                $cache->purge(CipiCache::routePath((string) $route));
            }
            $pages = (array) $this->argument('pages');
            if ($pages !== []) {
                $cache->purge($pages);
            }
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }
        if (! $cache->pending()) {
            $this->error('Nothing to purge: name a page, --route=<name> or --all');

            return self::INVALID;
        }
        $pages = $cache->pendingPages();
        try {
            $result = $cache->flush();
        } catch (PurgeFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($pages as $p) {
            $this->line("  {$p}");
        }
        $this->info($result->output);

        return self::SUCCESS;
    }
}
