<?php

return [
    /*
    | Purge at all. Off: every call is a no-op that says so — in tests, on a
    | laptop, anywhere that is not the Cipi server.
    */
    'enabled' => (bool) env('CIPI_CACHE_ENABLED', env('APP_ENV') === 'production'),

    /*
    | The Cipi app: its name on the server. Empty: the Linux user PHP runs as,
    | which on Cipi is the app's name.
    */
    'app' => env('CIPI_CACHE_APP'),

    /*
    | How a purge reaches Cipi:
    |   sudo — on the server, as the app's user: sudo cipi-cache-clear <app> <page>…
    |   api  — from anywhere, through the server's Cipi API (token with nginx-manage)
    */
    'driver' => env('CIPI_CACHE_DRIVER', 'sudo'),

    'api' => [
        'endpoint' => env('CIPI_API_URL'),
        'token' => env('CIPI_API_TOKEN'),
        'timeout' => 30,
        // Behind Cloudflare Access: the service token's two headers.
        'headers' => array_filter([
            'CF-Access-Client-Id' => env('CIPI_API_CF_ACCESS_CLIENT_ID'),
            'CF-Access-Client-Secret' => env('CIPI_API_CF_ACCESS_CLIENT_SECRET'),
        ]),
    ],

    /*
    | Gather the purges of a request (or a job, a command) and send them once,
    | when it ends. Off: each call purges at once.
    */
    'defer' => true,

    /*
    | The time a page is kept by the cipi.cache middleware when the route does
    | not say (cipi.cache:3600).
    */
    'ttl' => 600,
];
