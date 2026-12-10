<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_form_has_the_editor_and_images_upload(): void
    {
        $this->withoutVite();
        $this->seed();
        $admin = User::where('is_admin', true)->first();
        $post = Post::create(['locale' => 'he', 'title' => 'Test', 'slug' => 'test', 'body' => '<p>Hi</p><script>calc()</script>']);

        $this->actingAs($admin)->get("/admin/posts/{$post->id}/edit")->assertOk()
            ->assertSee('data-editor', false)->assertSee('data-dir="rtl"', false)->assertSee('name="csrf-token"', false)
            ->assertSee('&lt;script&gt;calc()&lt;/script&gt;', false);                       // raw HTML goes to the editor intact

        $res = $this->post('/admin/uploads/image', ['file' => UploadedFile::fake()->image('Sea View.jpg', 800, 600)])->assertOk();
        $loc = $res->json('location');
        $this->assertMatchesRegularExpression('#^/uploads/editor/\d{4}/\d{2}/sea-view-[a-z0-9]{6}\.jpg$#', $loc);
        $this->assertFileExists(public_path(ltrim($loc, '/')));
        @unlink(public_path(ltrim($loc, '/')));

        $this->post('/admin/uploads/image', ['file' => UploadedFile::fake()->create('x.php', 1, 'text/x-php')])->assertSessionHasErrors('file');
        auth()->logout();
        $this->post('/admin/uploads/image', ['file' => UploadedFile::fake()->image('a.jpg')])->assertRedirect();
    }
}
