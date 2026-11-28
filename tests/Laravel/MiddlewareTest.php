<?php

declare(strict_types=1);

namespace Cipi\Cache\Tests\Laravel;

use Cipi\Cache\Laravel\CipiCacheServiceProvider;
use Illuminate\Routing\Router;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * cipi.cache in a real Laravel, inside the `web` group: StartSession and the
 * CSRF middleware add their cookies after the route's middleware has run, so
 * what makes the response cacheable has to come after them.
 *
 * Run in CI with orchestra/testbench (see .github/workflows/tests.yml).
 */
final class MiddlewareTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [CipiCacheServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cipi-cache.enabled', false);
    }

    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->middleware('web')->group(function (Router $router) {
            $router->get('/cached', fn () => 'the same page for everyone')->middleware('cipi.cache:600');
            $router->post('/cached', fn () => 'a form')->middleware('cipi.cache:600');
            $router->get('/missing', fn () => abort(404))->middleware('cipi.cache:600');
            $router->get('/plain', fn () => 'a page');
            $router->get('/never', fn () => 'private')->middleware('cipi.nocache');
        });
    }

    #[Test]
    public function a_cached_route_in_the_web_group_is_public_and_sets_no_cookie(): void
    {
        $response = $this->get('/cached');

        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies(), 'no session or XSRF-TOKEN cookie');
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=600', (string) $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function a_visitor_who_sends_a_cookie_gets_the_usual_private_response(): void
    {
        $response = $this->withUnencryptedCookie('theme', 'dark')->get('/cached');

        $response->assertOk();
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function a_post_and_an_error_are_never_made_cacheable(): void
    {
        $post = $this->post('/cached');
        $this->assertStringNotContainsString('public', (string) $post->headers->get('Cache-Control'));

        $missing = $this->get('/missing');
        $missing->assertNotFound();
        $this->assertStringNotContainsString('public', (string) $missing->headers->get('Cache-Control'));
    }

    #[Test]
    public function other_routes_are_left_as_laravel_makes_them(): void
    {
        $plain = $this->get('/plain');
        $this->assertNotSame([], $plain->headers->getCookies(), 'the web group still sets its cookies');
        $this->assertStringNotContainsString('public', (string) $plain->headers->get('Cache-Control'));

        $never = $this->get('/never');
        $this->assertStringContainsString('no-store', (string) $never->headers->get('Cache-Control'));
    }
}
