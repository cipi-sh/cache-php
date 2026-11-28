<?php

declare(strict_types=1);

namespace Cipi\Cache;

/** What a purge did. */
final class Result
{
    /**
     * @param  list<string>  $pages  what was asked for; empty when every page was
     * @param  int|null  $files  cached files deleted, when Cipi said
     */
    public function __construct(
        public readonly bool $ok,
        public readonly bool $everything,
        public readonly array $pages,
        public readonly ?int $files,
        public readonly string $output,
    ) {}

    public static function nothing(): self
    {
        return new self(true, false, [], 0, 'Nothing to purge');
    }

    /** The number of files out of what cipi-cache-clear printed. */
    public static function filesIn(string $output): ?int
    {
        if (preg_match('/(\d+)\s+file\(s\)\s+purged/', $output, $m) || preg_match('/emptied\s+—\s+(\d+)\s+page/u', $output, $m)) {
            return (int) $m[1];
        }

        return str_contains($output, 'is off') ? 0 : null;
    }

    /** @return array{ok: bool, everything: bool, pages: list<string>, files: int|null, output: string} */
    public function toArray(): array
    {
        return ['ok' => $this->ok, 'everything' => $this->everything, 'pages' => $this->pages, 'files' => $this->files, 'output' => $this->output];
    }
}
