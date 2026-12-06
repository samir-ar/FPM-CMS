<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** CMS Push Notification list (owner 2026-12-05): picture shown, and who got it (member id, phone, photo / how many). */
class PushNotificationListTest extends CouncilTestCase
{
    private function jpegBase64(): string
    {
        $im = imagecreatetruecolor(40, 40);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 80, 20));
        ob_start();
        imagejpeg($im);

        return base64_encode(ob_get_clean());
    }

    private function rows(): array
    {
        $json = $this->getJson(route('admin.bulkpushnotification.index', [
            'draw' => 1, 'start' => 0, 'length' => 10, 'order' => [['column' => 0, 'dir' => 'desc']],
            'columns' => [['data' => 'id', 'name' => 'id', 'searchable' => 'true', 'orderable' => 'true']],
        ], false), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

        return collect($json)->keyBy('id')->all();
    }

    public function test_a_one_member_notification_shows_his_member_id_phone_and_photo_and_a_bulk_one_shows_the_count()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $one = $this->makeAppUser('T Wish One', '99900000091', ['custom_image' => $this->jpegBase64(), 'phone_number' => '96170000091']);
        $b1 = $this->makeAppUser('T Bulk 1', '99900000092');
        $b2 = $this->makeAppUser('T Bulk 2', '99900000093');
        $b3 = $this->makeAppUser('T Bulk 3', '99900000094');

        $wish = DB::table('notifications')->insertGetId(['title' => 'T Happy Birthday', 'text' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users_notifications')->insert(['user_id' => $one, 'notification_id' => $wish, 'created_at' => now(), 'updated_at' => now()]);
        $bulk = DB::table('notifications')->insertGetId(['title' => 'T Bulk', 'text' => 'y', 'image' => '1733300000t-pic.jpg', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$b1, $b2, $b3] as $u) {
            DB::table('users_notifications')->insert(['user_id' => $u, 'notification_id' => $bulk, 'created_at' => now(), 'updated_at' => now()]);
        }

        $rows = $this->rows();

        $this->assertSame(now()->format('Y-m-d H:i'), $rows[$wish]['created_at']);
        $this->assertSame('1 member', $rows[$wish]['recipients']);
        $this->assertSame('99900000091', $rows[$wish]['member_id']);
        $this->assertSame('96170000091', $rows[$wish]['phone']);
        $this->assertStringContainsString(route('admin.bulkpushnotification.memberphoto', $one, false), $rows[$wish]['member_photo']);
        $this->assertSame('', (string) $rows[$wish]['image']);

        $this->assertSame('3 members', $rows[$bulk]['recipients']);
        $this->assertSame('', $rows[$bulk]['member_id']);
        $this->assertSame('', $rows[$bulk]['phone']);
        $this->assertSame('', $rows[$bulk]['member_photo']);
        $this->assertStringContainsString('images/notification_images/1733300000t-pic.jpg', $rows[$bulk]['image']);

        // the photo itself, under the list's own permission
        $this->get(route('admin.bulkpushnotification.memberphoto', $one, false))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    // 2026-12-05: the picture address missed its folder (images/notification_images): S3 answered 403 and no phone
    // ever showed a picture sent from "Send Notification".
    public function test_send_notification_sends_the_picture_address_with_its_folder()
    {
        \Illuminate\Support\Facades\Storage::fake('s3');
        \Illuminate\Support\Facades\Event::fake([\App\Events\NewItem::class]);
        $this->actingAs($this->adminUser(), 'admin');

        $im = imagecreatetruecolor(30, 30);
        ob_start();
        imagejpeg($im);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('t pic.jpg', ob_get_clean());

        $this->post(route('admin.bulkpushnotification.store', [], false), [
            'title' => 'T picture address', 'text' => 'x', 'member_ids' => '99900000096', 'image' => $file,
        ])->assertRedirect();

        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\NewItem::class, function ($e) {
            $url = (string) $e->request->input('image_path');
            $name = (string) $e->request->input('notification_image');

            return $name !== '' && str_contains($url, 'images/notification_images/' . $name)
                && $e->request->input('image') === $url;
        });
    }
}
