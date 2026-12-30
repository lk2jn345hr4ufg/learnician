<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function lead(array $attrs = []): Lead
    {
        return Lead::create($attrs + ['name' => 'Anna', 'email' => 'a@example.com', 'phone' => '+357', 'message' => 'Hi', 'locale' => 'en']);
    }

    public function test_admin_deletes_one_selected_and_all_done_requests(): void
    {
        $this->withoutVite();
        $this->seed();
        $admin = User::where('is_admin', true)->first();
        [$a, $b, $c, $done1, $done2, $keep] = [$this->lead(), $this->lead(), $this->lead(), $this->lead(['is_handled' => true]), $this->lead(['is_handled' => true]), $this->lead()];

        $this->actingAs($admin)->get('/admin/leads')->assertOk()->assertSee('Delete selected')->assertSee('Delete all done');

        $this->actingAs($admin)->delete("/admin/leads/{$a->id}")->assertRedirect();
        $this->assertModelMissing($a);

        $this->actingAs($admin)->post('/admin/leads/bulk-delete', ['ids' => [$b->id, $c->id]])->assertSessionHas('ok', '2 requests deleted.');
        $this->assertModelMissing($b);
        $this->assertModelMissing($c);

        $this->actingAs($admin)->post('/admin/leads/bulk-delete', ['handled' => 1])->assertSessionHas('ok', '2 requests deleted.');
        $this->assertSame([$keep->id], Lead::pluck('id')->all());
        $this->assertNotNull($done1) && $this->assertNotNull($done2);
    }

    public function test_guests_cannot_delete(): void
    {
        $lead = $this->lead();
        $this->delete("/admin/leads/{$lead->id}")->assertRedirect();
        $this->post('/admin/leads/bulk-delete', ['handled' => 1]);
        $this->assertModelExists($lead);
    }
}
