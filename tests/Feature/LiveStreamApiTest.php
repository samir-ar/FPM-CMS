<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\ApiController;
use App\Http\Repositories\V2\LiveStreamsRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// The app's live-stream answer (owner 2026-12-06: the new app shows a red «مباشر» card from it).
class LiveStreamApiTest extends CouncilTestCase
{
    private function ask(?array $groups): array
    {
        $r = Request::create('/x', 'POST', $groups === null ? [] : ['groups' => $groups]);
        app()->instance('request', $r);

        return app(ApiController::class)->getLiveStream($r, app(LiveStreamsRepository::class));
    }

    public function test_a_member_without_groups_gets_an_answer_not_an_error()
    {
        $answer = $this->ask(null);
        $this->assertArrayHasKey('is_stream_active', $answer);
        $this->assertArrayHasKey('stream', $answer);
    }

    public function test_switched_on_with_a_link_reaches_every_member_through_group_81()
    {
        $stream = DB::table('live_streams')->orderBy('id')->first();
        if (!$stream || !DB::table('live_streams_groups')->where('live_stream_id', $stream->id)->whereIn('group_group_id', [81, 82])->exists()) {
            $this->markTestSkipped('Needs the live_streams row linked to group 81 or 82 (as on staging/production).');
        }
        DB::table('settings')->where('slug', 'live_stream')->update(['bool_flag' => 1]);
        DB::table('live_streams')->where('id', $stream->id)->update(['live_stream' => 'https://t.example/live.m3u8']);

        $answer = $this->ask([999999]);
        $this->assertTrue((bool) $answer['is_stream_active']);
        $this->assertSame('https://t.example/live.m3u8', $answer['stream']);
    }
}
