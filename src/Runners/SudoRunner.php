<?php

declare(strict_types=1);

namespace Cipi\Cache\Runners;

use Cipi\Cache\Result;
use Cipi\Cache\Runner;

/**
 * On the Cipi server, as the app's own user:
 *
 *   sudo -n /usr/local/bin/cipi-cache-clear <app> [<page>…]
 *
 * the one thing that user may ask root for about the cache, with no
 * password and for its own app only. Run without a shell (proc_open with an
 * array), 500 pages a call.
 */
final class SudoRunner implements Runner
{
    public const HELPER = '/usr/local/bin/cipi-cache-clear';

    public const MAX_PER_CALL = 500;

    /** @var callable(list<string>): array{0: int, 1: string} */
    private $exec;

    public function __construct(?callable $exec = null, private string $helper = self::HELPER)
    {
        $this->exec = $exec ?? [self::class, 'exec'];
    }

    public function purge(string $app, array $pages): Result
    {
        $outputs = [];
        $ok = true;
        $files = 0;
        $counted = true;
        foreach ($pages === [] ? [[]] : array_chunk($pages, self::MAX_PER_CALL) as $chunk) {
            [$code, $out] = ($this->exec)(array_merge(['sudo', '-n', $this->helper, $app], $chunk));
            $out = trim($out);
            $outputs[] = $out;
            $ok = $ok && $code === 0;
            $n = Result::filesIn($out);
            $n === null ? $counted = false : $files += $n;
        }

        return new Result($ok, $pages === [], $pages, $counted ? $files : null, implode("\n", array_filter($outputs)));
    }

    /**
     * @param  list<string>  $argv
     * @return array{0: int, 1: string}
     */
    public static function exec(array $argv): array
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (function_exists('proc_open') && ! in_array('proc_open', $disabled, true)) {
            $proc = @proc_open($argv, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($proc)) {
                $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);

                return [proc_close($proc), $out];
            }
        }
        if (function_exists('exec') && ! in_array('exec', $disabled, true)) {
            $lines = [];
            $code = 1;
            @exec(implode(' ', array_map('escapeshellarg', $argv)) . ' 2>&1', $lines, $code);

            return [$code, implode("\n", $lines)];
        }

        return [127, 'PHP may not run commands here (proc_open and exec are disabled)'];
    }
}
