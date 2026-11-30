<?php

namespace Tests\Feature;

use App\Models\NewsItem;
use Database\Seeders\NewsItemsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_name_is_pickstat_by_default_env_example(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('APP_NAME=PickStat', $env);
        $this->assertStringContainsString('hello@pickstat.ru', $env);
    }

    public function test_layout_has_pickstat_title_favicon_and_meta(): void
    {
        config(['app.name' => 'PickStat']);

        $this->get('/about')
            ->assertOk()
            ->assertSee('<title inertia>PickStat</title>', false)
            ->assertSee('favicon.ico', false)
            ->assertSee('favicon.svg', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertSee('site.webmanifest', false)
            ->assertSee('property="og:site_name" content="PickStat"', false)
            ->assertDontSee('MatchIQ');
    }

    public function test_brand_assets_exist_in_public(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'favicon-32x32.png', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'logo.svg', 'site.webmanifest'] as $file) {
            $this->assertFileExists(public_path($file));
        }

        $this->assertStringContainsString('PickStat', file_get_contents(public_path('logo.svg')));
        $this->assertSame('PickStat', json_decode(file_get_contents(public_path('site.webmanifest')), true)['name']);
    }

    public function test_news_seed_uses_pickstat_brand(): void
    {
        $this->seed(NewsItemsSeeder::class);

        $this->assertSame(0, NewsItem::where('slug', 'like', 'matchiq%')->count());
        $this->assertSame(0, NewsItem::where('tag', 'MatchIQ')->count());
        $this->assertGreaterThan(0, NewsItem::where('tag', 'PickStat')->count());

        foreach (NewsItem::where('slug', 'like', 'pickstat-%')->get() as $item) {
            $this->assertFileExists(public_path($item->image_url));
        }
    }

    public function test_user_visible_sources_do_not_contain_old_brand(): void
    {
        foreach (['resources/js/Pages/About.vue', 'resources/js/Layouts/AppLayout.vue', 'resources/js/Layouts/GuestLayout.vue', 'resources/js/Components/RatingRules.vue'] as $path) {
            $this->assertStringNotContainsString('MatchIQ', file_get_contents(base_path($path)), $path);
        }

        $this->assertStringContainsString('PickStat', file_get_contents(base_path('resources/js/Pages/About.vue')));
    }
}
