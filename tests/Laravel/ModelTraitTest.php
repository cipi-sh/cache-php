<?php

declare(strict_types=1);

namespace Cipi\Cache\Tests\Laravel;

use Cipi\Cache\Laravel\CipiCacheServiceProvider;
use Cipi\Cache\Laravel\PurgesPageCache;
use Cipi\Cache\PageCache;
use Cipi\Cache\Runners\FakeRunner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class ModelTraitTest extends TestCase
{
    private FakeRunner $fake;

    protected function getPackageProviders($app): array
    {
        return [CipiCacheServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $this->fake = new FakeRunner();
        $app->singleton(PageCache::class, fn () => (new PageCache('blog', $this->fake))->defer());
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('cipi_posts', function ($t) {
            $t->id();
            $t->string('slug');
        });
    }

    #[Test]
    public function saving_purges_its_pages_and_the_old_ones_after_a_change_of_slug(): void
    {
        $post = CipiPost::query()->create(['slug' => 'hello']);
        $post->update(['slug' => 'hello-world']);
        app(PageCache::class)->flush();

        $this->assertContains('/blog/hello/', $this->fake->pages());
        $this->assertContains('/blog/hello-world/', $this->fake->pages());
        $this->assertContains('/blog/*', $this->fake->pages());
    }

    #[Test]
    public function a_page_that_is_not_one_never_fails_the_save(): void
    {
        $post = CipiBrokenPost::query()->create(['slug' => 'x']);

        $this->assertTrue($post->exists);
    }
}

class CipiPost extends Model
{
    use PurgesPageCache;

    protected $table = 'cipi_posts';

    protected $guarded = [];

    public $timestamps = false;

    public function cachedPages(): array
    {
        return ["/blog/{$this->slug}/", '/blog/*'];
    }
}

class CipiBrokenPost extends Model
{
    use PurgesPageCache;

    protected $table = 'cipi_posts';

    protected $guarded = [];

    public $timestamps = false;

    public function cachedPages(): array
    {
        return ['not a page'];
    }
}
