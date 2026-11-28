<?php

declare(strict_types=1);

namespace Cipi\Cache\Runners;

use Cipi\Cache\Result;
use Cipi\Cache\Runner;

/**
 * From anywhere, through the server's Cipi API — a queue worker or a CMS on
 * another machine, a CI job:
 *
 *   POST {endpoint}/api/apps/{app}/cache/purge   {"paths": […]}
 *   POST {endpoint}/api/apps/{app}/cache/clear
 *
 * with a token that has the nginx-manage ability (`cipi api token create`).
 * No dependency: PHP's own HTTP stream, or a callable of yours.
 */
final class ApiRunner implements Runner
{
    public const MAX_PER_CALL = 500;

    /** @var callable(string, string, array<string, string>, string): array{0: int, 1: string} method, url, headers, body → [status, body] */
    private $http;

    public function __construct(
        private string $endpoint,
        private string $token,
        ?callable $http = null,
        private int $timeout = 30,
        /** @var array<string, string> e.g. Cloudflare Access service-token headers */
        private array $headers = [],
    ) {
        $this->endpoint = rtrim($endpoint, '/');
        $this->http = $http ?? fn (string $m, string $u, array $h, string $b) => self::send($m, $u, $h, $b, $this->timeout);
    }

    public function purge(string $app, array $pages): Result
    {
        $headers = $this->headers + [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        $base = $this->endpoint . '/api/apps/' . rawurlencode($app) . '/cache/';
        if ($pages === []) {
            [$status, $body] = ($this->http)('POST', $base . 'clear', $headers, '{}');
            $data = json_decode($body, true);
            $ok = $status === 200 && is_array($data);

            return new Result($ok, true, [], $ok ? (int) ($data['data']['cleared'] ?? 0) : null, $ok ? 'Every page purged' : self::error($status, $data, $body));
        }

        $files = 0;
        $ok = true;
        $errors = [];
        foreach (array_chunk($pages, self::MAX_PER_CALL) as $chunk) {
            [$status, $body] = ($this->http)('POST', $base . 'purge', $headers, (string) json_encode(['paths' => $chunk], JSON_UNESCAPED_SLASHES));
            $data = json_decode($body, true);
            if ($status === 200 && is_array($data)) {
                $files += (int) ($data['data']['purged'] ?? 0);
            } else {
                $ok = false;
                $errors[] = self::error($status, $data, $body);
            }
        }

        return new Result($ok, false, $pages, $ok ? $files : null, $ok ? "{$files} file(s) purged for " . count($pages) . ' page(s)' : implode("\n", $errors));
    }

    private static function error(int $status, mixed $data, string $body): string
    {
        $message = is_array($data) ? (string) ($data['error'] ?? $data['message'] ?? '') : '';

        return "HTTP {$status}" . ($message !== '' ? ": {$message}" : ($status === 0 ? ': ' . $body : ''));
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{0: int, 1: string}
     */
    public static function send(string $method, string $url, array $headers, string $body, int $timeout): array
    {
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = "{$k}: {$v}";
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $lines),
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            return [0, 'no answer from ' . parse_url($url, PHP_URL_HOST)];
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1];
            }
        }

        return [$status, $response];
    }
}
