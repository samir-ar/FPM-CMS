<?php

namespace Tests\Feature;

use App\V2\CommunityPost;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** Admin adds a Community post straight from the CMS (owner, 2026-12-14). */
class CommunityPostCmsAddTest extends CouncilTestCase
{
    private function typeId()
    {
        $id = DB::table('business_types')->value('id');
        $this->assertNotNull($id, 'the test needs one business type');

        return $id;
    }

    public function test_the_list_has_an_add_button_and_the_form_opens()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $this->get(route('admin.community-posts.index', [], false))->assertOk()->assertSee('Add Community Post');
        $this->get(route('admin.community-posts.create', [], false))->assertOk()->assertSee('Add Community Post');
    }

    public function test_an_admin_post_is_saved_for_no_member_and_approved_at_once()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $this->post(route('admin.community-posts.store', [], false), [
            'first_name' => 'T Added', 'last_name' => 'ByAdmin', 'business_type_id' => $this->typeId(), 'language' => 'ar',
            'status' => 'approved', 'business_description' => 'وصف',
        ])->assertRedirect(route('admin.community-posts.index', [], false));

        $p = CommunityPost::where('first_name', 'T Added')->latest('id')->firstOrFail();
        $this->assertSame(0, (int) $p->user_id);
        $this->assertSame('approved', $p->status);
        $this->assertNotNull($p->approved_at);
    }

    public function test_required_fields_are_checked()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $this->post(route('admin.community-posts.store', [], false), ['first_name' => 'T Missing'])
            ->assertSessionHasErrors(['last_name', 'business_type_id', 'language', 'status']);
        $this->assertFalse(CommunityPost::where('first_name', 'T Missing')->exists());
    }
}
