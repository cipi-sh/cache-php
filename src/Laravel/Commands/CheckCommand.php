<?php

declare(strict_types=1);

namespace Cipi\Cache\Laravel\Commands;

use Cipi\Cache\Laravel\CipiCache;
use Illuminate\Console\Command;

final class CheckCommand extends Command
{
    protected $signature = 'cipi:cache:check';

    protected $description = 'Whether this app reaches Cipi to purge its page cache';

    public function handle(CipiCache $cipi): int
    {
        $this->line('App:     ' . $cipi->app());
        $this->line('Driver:  ' . config('cipi-cache.driver', 'sudo'));
        $this->line('Enabled: ' . (config('cipi-cache.enabled') ? 'yes' : 'no (CIPI_CACHE_ENABLED)'));
        $r = $cipi->cache()->check();
        if (! $r->ok) {
            $this->error('Cipi not reached: ' . $r->output);

            return self::FAILURE;
        }
        $this->info(str_contains($r->output, 'is off') ? "Cipi answers, and the page cache of this app is off: cipi cache {$cipi->app()} on" : 'Cipi answers: this app can purge its pages.');

        return self::SUCCESS;
    }
}
