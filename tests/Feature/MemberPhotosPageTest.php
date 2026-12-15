<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\ApiController;
use App\V2\AppUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** The CMS "Uploaded photos" page and app_users.photo_status (0 waiting, 1 approved, 2 synced to TWH), 2026-12-03. */
class MemberPhotosPageTest extends CouncilTestCase
{
    private function jpegBase64(): string
    {
        $im = imagecreatetruecolor(40, 40);
        imagefill($im, 0, 0, imagecolorallocate($im, 20, 80, 160));
        ob_start();
        imagejpeg($im);

        return base64_encode(ob_get_clean());
    }

    private function withUpload(string $name, int $status = 0): int
    {
        // a made-up member id: a real member may already have an active account (a second one would be created hidden)
        return $this->makeAppUser($name, '9990000009' . $status, ['custom_image' => $this->jpegBase64(), 'photo_status' => $status]);
    }

    private function api(int $userId, string $method, array $data = []): int
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => AppUser::withTrashed()->find($userId)]);

        return app(ApiController::class)->$method($r)->getStatusCode();
    }

    public function test_the_page_lists_waiting_photos_with_both_pictures_and_approve_moves_it_to_1()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $id = $this->withUpload('T Photo Waiting');

        $this->get(route('admin.member-photos.index', [], false))->assertOk()
            ->assertSee(route('admin.member-photos.uploaded', $id, false), false)
            ->assertSee('Approve');

        $this->get(route('admin.member-photos.uploaded', $id, false))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->from(route('admin.member-photos.index', [], false))
            ->post(route('admin.member-photos.approve', $id, false))->assertRedirect()->assertSessionHas('message');
        $this->assertSame(1, (int) DB::table('app_users')->where('id', $id)->value('photo_status'));

        // approving again changes nothing (and never touches a synced one)
        $this->post(route('admin.member-photos.approve', $id, false))->assertSessionHasErrors();
        DB::table('app_users')->where('id', $id)->update(['photo_status' => 2]);
        $this->post(route('admin.member-photos.approve', $id, false));
        $this->assertSame(2, (int) DB::table('app_users')->where('id', $id)->value('photo_status'));
    }

    public function test_the_tabs_separate_waiting_approved_and_synced()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $w = $this->withUpload('T Photo W', 0);
        $a = $this->makeAppUser('T Photo A', '99900000082', ['custom_image' => $this->jpegBase64(), 'photo_status' => 1]);
        $s = $this->makeAppUser('T Photo S', '99900000083', ['custom_image' => $this->jpegBase64(), 'photo_status' => 2]);

        $see = fn($show) => $this->get(route('admin.member-photos.index', ['show' => $show], false))->assertOk()->getContent();
        $url = fn($id) => route('admin.member-photos.uploaded', $id, false);

        $approved = $see('approved');
        $this->assertStringContainsString($url($a), $approved);
        $this->assertStringNotContainsString($url($s), $approved);
        $this->assertStringContainsString($url($s), $see('synced'));
        $this->assertStringNotContainsString($url($w), $see('synced'));
    }

    public function test_a_member_without_an_uploaded_photo_is_not_listed_and_cannot_be_approved()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $id = $this->makeAppUser('T No Photo', '99900000084');

        $this->assertStringNotContainsString(route('admin.member-photos.uploaded', $id, false),
            $this->get(route('admin.member-photos.index', ['show' => 'all'], false))->getContent());
        $this->post(route('admin.member-photos.approve', $id, false));
        $this->assertSame(0, (int) DB::table('app_users')->where('id', $id)->value('photo_status'));
    }

    public function test_a_new_upload_or_removing_the_photo_goes_back_to_0()
    {
        $id = $this->makeAppUser('T Photo Reset', '99900000085', ['custom_image' => $this->jpegBase64(), 'photo_status' => 2]);

        $this->assertSame(200, $this->api($id, 'uploadProfilePhoto', ['image' => $this->jpegBase64()]));
        $this->assertSame(0, (int) DB::table('app_users')->where('id', $id)->value('photo_status'), 'a new photo must be approved again');

        DB::table('app_users')->where('id', $id)->update(['photo_status' => 1]);
        $this->api($id, 'removeProfilePhoto');
        $this->assertSame(0, (int) DB::table('app_users')->where('id', $id)->value('photo_status'));
    }

    public function test_the_party_photo_is_served_from_fpm_users()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $memberId = DB::table('fpm_users')->whereNotNull('PersonImage')->whereRaw('LENGTH(PersonImage) > 100')->value('MemberId');
        if ($memberId === null) $this->markTestSkipped('No fpm_users photo locally.');

        $this->get(route('admin.member-photos.party', $memberId, false))->assertOk();
        $this->get(route('admin.member-photos.party', 1, false))->assertNotFound();
    }

    public function test_decline_removes_a_waiting_photo_and_never_touches_an_approved_or_synced_one()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $waiting = $this->withUpload('T Photo Decline');
        $this->get(route('admin.member-photos.index', [], false))->assertOk()->assertSee('Decline');

        $this->from(route('admin.member-photos.index', [], false))
            ->post(route('admin.member-photos.decline', $waiting, false))->assertRedirect()->assertSessionHas('message');
        $row = DB::table('app_users')->where('id', $waiting)->first();
        $this->assertNull($row->custom_image);
        $this->assertSame(0, (int) $row->photo_status);

        // no longer listed, and declining again changes nothing
        $this->post(route('admin.member-photos.decline', $waiting, false))->assertSessionHasErrors();

        foreach ([1, 2] as $status) {
            $id = $this->withUpload('T Photo Keep' . $status, $status);
            $this->post(route('admin.member-photos.decline', $id, false))->assertSessionHasErrors();
            $this->assertNotEmpty(DB::table('app_users')->where('id', $id)->value('custom_image'));
            $this->assertSame($status, (int) DB::table('app_users')->where('id', $id)->value('photo_status'));
        }
    }
}
