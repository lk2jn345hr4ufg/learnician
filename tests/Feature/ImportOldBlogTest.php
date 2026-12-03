<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportOldBlogTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/blog'));
        parent::tearDown();
    }

    public function test_imports_posts_with_same_urls_dates_images_and_calculators(): void
    {
        $this->seed();
        $this->withoutVite();
        $chrome = fn ($inner) => '<html><head><title>T</title><meta name="description" content=""></head><body>
            <header><img src="/assets/logo-abc.png"><nav><a href="/cyprus/en/blog">Blog</a><a href="/cyprus/ru/blog/fish-meze-paphos">RU</a></nav></header>
            <main><div class="container"><div class="crumbs">Home page / Cyprus / English</div>' . $inner . '</div></main>
            <footer>© Learnician</footer></body></html>';

        Http::fake([
            'learnician.com/cyprus/en/blog' => Http::response($chrome('<h1>Blog</h1>
                <div class="card"><a href="/cyprus/en/blog/fish-meze-paphos">Best Fish Meze in Paphos</a><span>Jul 1, 2026</span></div>
                <div class="card"><a href="/cyprus/en/blog/water-intake-calculator">Water Intake Calculator</a><span>Apr 7, 2026</span></div>
                <div class="card"><a href="https://learnician.com/cyprus/en/blog/Venecianskie%20mosty-na-Kipre">Venetian bridges in Cyprus</a><span>Apr 29, 2024</span></div>
                <div class="card"><a href="/cyprus/en/blog/ai-nude-generators">Best AI Nude Generators</a></div>')),
            'learnician.com/cyprus/en/blog/fish-meze-paphos' => Http::response($chrome('<h1>Best Fish Meze in Paphos</h1>
                <p><b>Published On:</b> 15/07/2026</p>
                <h3>Quick Summary</h3><ul><li>Fresh catch daily</li></ul>
                <h2 class="x" style="color:red" onclick="evil()">Mobile-Friendly Quick Comparison Table</h2>
                <table><tr><th>Restaurant</th><th>Price</th></tr><tr><td>Psarolimano</td><td>€€</td></tr></table>
                <p>Fish meze is a long parade of small seafood plates that arrives course after course, a ritual every visitor to Paphos should try at least once in a seaside taverna.</p>
                <p><img src="/rails/active_storage/blobs/meze.jpg" alt="Meze"> See <a href="https://learnician.com/cyprus/en/blog/meze-paphos">our meze guide</a>.</p>
                <script>alert(1)</script>')),
            'learnician.com/cyprus/en/blog/water-intake-calculator' => Http::response($chrome('<h1>Water Intake Calculator</h1>
                <div><strong>Published On:</strong> 07/04/2026</div>
                <p>Work out how much water you need every day based on your weight, activity level and climate. Enter your details below and press calculate to see the result in litres and cups.</p>
                <form id="calc"><label for="w">Body weight</label><input id="w" type="number" oninput="calc()"><button type="button" onclick="calc()">Calculate Water</button><output id="res"></output></form>
                <script>function calc(){document.getElementById("res").textContent = document.getElementById("w").value * 0.033;}</script>')),
            'learnician.com/cyprus/en/blog/Venecianskie%20mosty-na-Kipre' => Http::response($chrome('<h1>Venetian bridges in Cyprus</h1><p>' . str_repeat('Old stone bridges built across the rivers of Troodos. ', 10) . '</p>')),
            'learnician.com/rails/active_storage/blobs/meze.jpg' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
            '*' => Http::response('', 404),
        ]);

        $this->artisan('blog:import-old', ['--market' => 'cyprus', '--locale' => 'en', '--exclude' => '/nude|deepnude|undress/i'])
            ->assertSuccessful();

        $this->assertSame(3, Post::count());
        $p = Post::where('slug', 'fish-meze-paphos')->first();
        $this->assertSame('Best Fish Meze in Paphos', $p->title);
        $this->assertSame('2026-07-15', $p->published_at->toDateString());
        $this->assertStringContainsString('<table>', $p->body);
        $this->assertStringContainsString('<h3>Quick Summary</h3>', $p->body);
        $this->assertStringNotContainsString('Published On', $p->body);
        $this->assertStringNotContainsString('Home page /', $p->body);
        $this->assertStringNotContainsString('<script', $p->body);
        $this->assertStringNotContainsString('onclick', $p->body);
        $this->assertStringNotContainsString('<h1', $p->body);
        $this->assertStringNotContainsString('logo-abc', $p->body);
        $this->assertStringContainsString('href="/cyprus/en/blog/meze-paphos"', $p->body);             // internal link made relative
        $this->assertMatchesRegularExpression('#src="/uploads/blog/en-fish-meze-paphos/meze-[0-9a-f]{6}\.jpg"#', $p->body);
        $this->assertSame('JPEGDATA', File::get(public_path(ltrim($p->cover, '/'))));
        $this->assertStringContainsString('Fish meze is a long parade', $p->excerpt);

        $calc = Post::where('slug', 'water-intake-calculator')->first();
        $this->assertSame('2026-04-07', $calc->published_at->toDateString());
        $this->assertStringContainsString('<script>function calc()', $calc->body);              // calculators keep their JS
        $this->assertStringContainsString('<input id="w" type="number" oninput="calc()">', $calc->body);

        $this->assertTrue(Post::where('slug', 'Venecianskie mosty-na-Kipre')->exists());
        $this->assertFalse(Post::where('slug', 'ai-nude-generators')->exists());

        // same URLs work on the new site
        $this->get('/cyprus/en/blog/fish-meze-paphos')->assertOk()->assertSee('Psarolimano');
        $this->get('/cyprus/en/blog/Venecianskie%20mosty-na-Kipre')->assertOk();
        $this->get('/cyprus/en/blog')->assertSee('Water Intake Calculator');

        // re-run: nothing is duplicated (the excluded post's page is 404 in this fake, so it just fails)
        $this->artisan('blog:import-old', ['--market' => 'cyprus', '--locale' => 'en'])->assertSuccessful();
        $this->assertSame(3, Post::count());
    }
}
