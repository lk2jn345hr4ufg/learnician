<?php

namespace Tests\Feature;

use App\Models\NotFoundLog;
use App\Models\Property;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedirectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    public function test_exact_prefix_and_regex_rules(): void
    {
        Redirect::create(['from_path' => 'https://learnician.com/Old-Page/?x=1', 'to_url' => '/cyprus/en/blog', 'match_type' => 'exact']);
        Redirect::create(['from_path' => '/old-catalog/*', 'to_url' => '/cyprus/en/properties/$1', 'match_type' => 'prefix', 'status' => 302]);
        Redirect::create(['from_path' => '#^/p/(\d+)$#', 'to_url' => '/cyprus/en/property/$1', 'match_type' => 'regex']);
        Redirect::create(['from_path' => '/inactive', 'to_url' => '/x', 'is_active' => false]);

        $this->get('/old-page')->assertStatus(301)->assertRedirect('/cyprus/en/blog');        // case/slash-insensitive
        $this->get('/old-page/?utm_source=fb')->assertRedirect('/cyprus/en/blog');           // query dropped by default
        $this->get('/old-catalog/apartments')->assertStatus(302)->assertRedirect('/cyprus/en/properties/apartments');
        $this->get('/p/42')->assertRedirect('/cyprus/en/property/42');
        $this->get('/inactive')->assertNotFound();

        $this->assertSame(2, Redirect::where('from_path', '/Old-Page')->value('hits'));
    }

    public function test_redirect_wins_over_existing_route_and_keeps_query_when_asked(): void
    {
        Redirect::create(['from_path' => '/cyprus/en/blog', 'to_url' => 'https://blog.example.com/', 'preserve_query' => true]);
        $this->get('/cyprus/en/blog?page=2')->assertRedirect('https://blog.example.com/?page=2');
    }

    public function test_no_self_loop(): void
    {
        Redirect::create(['from_path' => '/cyprus/en/properties/*', 'to_url' => '/cyprus/en/properties', 'match_type' => 'prefix']);
        $this->get('/cyprus/en/properties')->assertOk();
        $this->get('/cyprus/en/properties/apartments')->assertRedirect('/cyprus/en/properties');
    }

    public function test_404s_are_logged_and_cleared_by_a_new_redirect(): void
    {
        $this->get('/some/old-page', ['referer' => 'https://google.com/'])->assertNotFound();
        $this->get('/some/old-page')->assertNotFound();
        $this->get('/build/missing.js')->assertNotFound();      // assets are not logged
        $log = NotFoundLog::first();
        $this->assertSame('/some/old-page', $log->path);
        $this->assertSame(2, $log->hits);
        $this->assertSame(1, NotFoundLog::count());

        $admin = User::where('is_admin', true)->first();
        $this->actingAs($admin)->get('/admin/redirects?tab=404')->assertOk()->assertSee('/some/old-page');
        $this->actingAs($admin)->get('/admin/redirects/create?from=/some/old-page')->assertOk()->assertSee('/some/old-page');
        $this->actingAs($admin)->post('/admin/redirects', [
            'from_path' => '/some/old-page', 'to_url' => '/cyprus/en/projects', 'match_type' => 'exact', 'status' => 301, 'is_active' => 1,
        ])->assertRedirect();
        $this->assertSame(0, NotFoundLog::count());
        $this->get('/some/old-page')->assertRedirect('/cyprus/en/projects');
    }

    public function test_admin_pages_import_export_and_validation(): void
    {
        $admin = User::where('is_admin', true)->first();
        $this->actingAs($admin);
        Redirect::query()->delete();     // drop the seeded old-site rules

        $this->post('/admin/redirects/import', ['lines' => "/a /cyprus/en\n# comment\n/b/* /cyprus/ru/\$1 302\nbroken-line\n/c, https://x.com/c"])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '3 redirect(s) imported') && str_contains($m, 'broken-line'));
        $this->assertSame(3, Redirect::count());
        $this->post('/admin/redirects/import', ['lines' => '/a /cyprus/uk'])->assertRedirect();
        $this->assertSame(3, Redirect::count());                       // updated, not duplicated
        $this->get('/a')->assertRedirect('/cyprus/uk');

        $this->get('/admin/redirects')->assertOk()->assertSee('/b/*');
        $this->get('/admin/redirects?tab=auto')->assertOk();
        $this->get('/admin/redirects?test=/b/villas')->assertSee('/cyprus/ru/villas');
        $this->get('/admin/redirects/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->post('/admin/redirects', ['from_path' => '/admin/sources', 'to_url' => '/x', 'match_type' => 'exact', 'status' => 301])->assertSessionHasErrors('from_path');
        $this->post('/admin/redirects', ['from_path' => '/x', 'to_url' => 'javascript:alert(1)', 'match_type' => 'exact', 'status' => 301])->assertSessionHasErrors('to_url');
        $this->post('/admin/redirects', ['from_path' => '#(#', 'to_url' => '/x', 'match_type' => 'regex', 'status' => 301])->assertSessionHasErrors('from_path');
        $this->get('/admin/sources')->assertOk();                      // admin never redirected
    }

    public function test_deleted_listing_shows_in_auto_tab(): void
    {
        $p = Property::create(['country_id' => 1, 'developer_id' => \App\Models\Developer::first()->id, 'title' => ['en' => 'Gone villa'], 'slug' => 'gone', 'status' => 'published']);
        $p->delete();
        $this->actingAs(User::where('is_admin', true)->first())->get('/admin/redirects?tab=auto')->assertSee('Gone villa')->assertSee('/properties/developers/');
    }
}
