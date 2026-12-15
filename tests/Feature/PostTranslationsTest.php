<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostTranslationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function makePost(string $locale, string $slug): Post
    {
        return Post::create(['locale' => $locale, 'country_id' => 1, 'title' => "T $slug", 'slug' => $slug, 'body' => '<p>x</p>', 'published_at' => now()->subDay()]);
    }

    public function test_untranslated_post_has_no_hreflang_and_other_languages_redirect_home(): void
    {
        $this->makePost('en', 'cyprus-tax-guide');

        $html = $this->get('/cyprus/en/blog/cyprus-tax-guide')->assertOk()->getContent();
        $this->assertStringNotContainsString('hreflang=', $html);
        // language switcher → home pages of the other languages
        $this->assertStringContainsString('href="' . url('cyprus/uk') . '"', $html);

        $this->get('/cyprus/uk/blog/cyprus-tax-guide')->assertStatus(301)->assertRedirect('/cyprus/uk');
        $this->get('/cyprus/ru/blog/cyprus-tax-guide')->assertStatus(301)->assertRedirect('/cyprus/ru');
        $this->get('/cyprus/en/blog/no-such-post')->assertNotFound();

        // other pages keep hreflang
        $this->assertStringContainsString('hreflang="uk"', $this->get('/cyprus/en/blog')->getContent());
    }

    public function test_linked_translations(): void
    {
        $en = $this->makePost('en', 'cyprus-tax-guide');
        $ru = $this->makePost('ru', 'nalogi-na-kipre');
        $uk = $this->makePost('uk', 'podatky-na-kipri');
        $this->actingAs(User::where('is_admin', true)->first());

        $this->get("/admin/posts/{$en->id}/edit")->assertOk()->assertSee('Translation (ru)')->assertDontSee('Translation (en)');
        $this->put("/admin/posts/{$en->id}", ['locale' => 'en', 'title' => $en->title, 'slug' => $en->slug, 'body' => '<p>x</p>',
            'published_at' => now()->subDay()->toDateString(), 'translation_ru' => $ru->id, 'translation_uk' => ''])->assertRedirect();
        $this->assertNotNull($en->fresh()->translation_group);
        $this->assertSame($en->fresh()->translation_group, $ru->fresh()->translation_group);
        $this->assertNull($uk->fresh()->translation_group);

        $html = $this->get('/cyprus/en/blog/cyprus-tax-guide')->getContent();
        $this->assertStringContainsString('<link rel="alternate" hreflang="ru" href="' . url('cyprus/ru/blog/nalogi-na-kipre') . '">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="' . url('cyprus/en/blog/cyprus-tax-guide') . '">', $html);
        $this->assertStringNotContainsString('hreflang="uk"', $html);
        $this->assertStringNotContainsString('hreflang="he"', $html);

        // the EN slug in RU → the RU translation; in UK (no translation) → UK home
        $this->get('/cyprus/ru/blog/cyprus-tax-guide')->assertStatus(301)->assertRedirect('/cyprus/ru/blog/nalogi-na-kipre');
        $this->get('/cyprus/uk/blog/cyprus-tax-guide')->assertStatus(301)->assertRedirect('/cyprus/uk');

        // the link shows on the RU post's form too; unlinking removes it on both sides
        $this->get("/admin/posts/{$ru->id}/edit")->assertSee('selected', false);
        $this->put("/admin/posts/{$en->id}", ['locale' => 'en', 'title' => $en->title, 'slug' => $en->slug, 'body' => '<p>x</p>', 'translation_ru' => ''])->assertRedirect();
        $this->assertNull($ru->fresh()->translation_group);
        $this->assertStringNotContainsString('hreflang=', $this->get('/cyprus/ru/blog/nalogi-na-kipre')->getContent());
    }
}
