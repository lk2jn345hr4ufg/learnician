<?php

namespace Tests\Feature;

use App\Models\Developer;
use App\Models\Project;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgenciesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->seed(DemoSeeder::class);
    }

    public function test_agencies_section(): void
    {
        $agency = Developer::where('slug', 'antaria-homes')->first();
        $this->assertTrue($agency->isAgency());
        $project = Project::first();
        $project->update(['developer_id' => $agency->id]);
        $project->properties()->update(['developer_id' => $agency->id]);

        // own section, not among developers
        $this->get('/cyprus/en/agencies')->assertOk()->assertSee('Real estate agencies')->assertSee('Antaria Homes')
            ->assertSee('href="' . route('agency', 'antaria-homes') . '"', false);
        $this->get('/cyprus/en/developers')->assertOk()->assertDontSee('Antaria Homes');
        $this->get('/cyprus/en')->assertSee('/cyprus/en/agencies', false);      // nav link (Cyprus has an agency)
        $this->get('/kz/ru')->assertDontSee('/kz/ru/agencies', false);

        $page = $this->get('/cyprus/en/properties/agencies/antaria-homes')->assertOk()->assertSee('Agency');
        $this->assertStringContainsString('<title>Antaria Homes — new-build projects in Cyprus', $page->getContent());
        // wrong section → 301 to the right one, both ways
        $this->get('/cyprus/en/properties/developers/antaria-homes')->assertRedirect('/cyprus/en/properties/agencies/antaria-homes');
        $this->get('/cyprus/en/properties/agencies/477-property-gallery')->assertRedirect('/cyprus/en/properties/developers/477-property-gallery');

        // cards and listing pages link to the agency page and call it an agency
        $this->get("/cyprus/en/project/{$project->routeSlug()}")->assertSee('/properties/agencies/antaria-homes', false)->assertSee('Agency');
        $unit = $project->properties()->first();
        $res = $this->get("/cyprus/en/property/{$unit->routeSlug()}")->assertOk()->assertSee('/properties/agencies/antaria-homes', false);
        $this->assertStringNotContainsString('Developer: Antaria', $res->getContent());   // meta description doesn't call it a developer

        $this->get('/sitemap.xml')->assertSee('/cyprus/en/properties/agencies/antaria-homes', false)->assertSee('/cyprus/en/agencies', false);
        $this->get('/cyprus/he/agencies')->assertOk()->assertSee('סוכנויות');
    }
}
