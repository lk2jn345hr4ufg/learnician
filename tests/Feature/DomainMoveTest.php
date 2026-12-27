<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainMoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        config(['app.url' => 'https://spiti.estate', 'app.brand' => 'Spiti.estate', 'seo.site' => 'Spiti.estate']);
        \Illuminate\Support\Facades\URL::forceRootUrl('https://spiti.estate');
    }

    public function test_old_domains_301_to_the_same_page_on_spiti_estate(): void
    {
        foreach ([
            'https://learnician.com/cyprus/en/properties/apartments/limassol?page=2' => 'https://spiti.estate/cyprus/en/properties/apartments/limassol?page=2',
            'https://www.learnician.com/cyprus/ru/blog' => 'https://spiti.estate/cyprus/ru/blog',
            'https://new.learnician.com/' => 'https://spiti.estate/',
            'https://www.spiti.estate/kz/ru' => 'https://spiti.estate/kz/ru',
            'http://www.spiti.estate/' => 'https://spiti.estate/',
            'http://www.spiti.estate/cyprus/en/project/12-x?a=1' => 'https://spiti.estate/cyprus/en/project/12-x?a=1',
            'http://spiti.estate/cyprus/uk' => 'https://spiti.estate/cyprus/uk',
            'http://learnician.com/cyprus/en' => 'https://spiti.estate/cyprus/en',
            'https://learnician.com/admin' => 'https://spiti.estate/admin',
        ] as $from => $to) {
            $this->get($from)->assertStatus(301)->assertRedirect($to);
        }
        // the real domain works normally (also when Cloudflare says the visitor came over https)
        $this->get('https://spiti.estate/cyprus/en')->assertOk();
        $this->get('http://spiti.estate/cyprus/en', ['X-Forwarded-Proto' => 'https'])->assertOk();
    }

    public function test_brand_everywhere(): void
    {
        $html = $this->get('https://spiti.estate/cyprus/en/projects')->assertOk()->getContent();
        $this->assertStringContainsString('<meta property="og:site_name" content="Spiti.estate">', $html);
        $this->assertStringContainsString('| Spiti.estate</title>', $html);
        $this->assertStringContainsString('spiti<span', $html);
        $this->assertStringContainsString('M24 9 39 21v18H9V21z', $html); // house-and-key mark
        $this->assertStringContainsString('href="/favicon.svg"', $html);
        $this->assertStringContainsString('href="/site.webmanifest"', $html);
        foreach (['favicon.ico', 'favicon.svg', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'site.webmanifest'] as $f) {
            $this->assertFileExists(public_path($f));
        }
        $this->assertStringNotContainsString('Learnician', $html);
        $this->seed(\Database\Seeders\DemoSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('sitemap.xml');
        $this->assertStringContainsString('<loc>https://spiti.estate/cyprus/en', $this->get('https://spiti.estate/sitemap.xml')->getContent());
    }

    public function test_absolute_old_links_in_content_become_relative(): void
    {
        $post = Post::create(['locale' => 'en', 'title' => 'T', 'slug' => 't', 'published_at' => now(),
            'body' => '<p><a href="https://learnician.com/cyprus/en/blog/tax">tax</a> <a href="https://www.learnician.com">home</a> <img src="https://learnician.com/uploads/blog/a.jpg"> <a href="https://learnician.community.org/x">other</a></p>']);
        $this->artisan('content:replace-domain --dry-run')->expectsOutputToContain('Would change 1 row')->assertSuccessful();
        $this->artisan('content:replace-domain')->assertSuccessful();
        $this->assertSame('<p><a href="/cyprus/en/blog/tax">tax</a> <a href="/">home</a> <img src="/uploads/blog/a.jpg"> <a href="https://learnician.community.org/x">other</a></p>', $post->fresh()->body);
    }
}
