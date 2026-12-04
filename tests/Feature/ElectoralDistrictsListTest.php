<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// The app's القضاء list (FPM Talent, FPM Academy): a district with no towns is not sent, so the three joint districts
// that have a second, empty row with the same name show once (owner saw them twice, 2026-12-04).
class ElectoralDistrictsListTest extends CouncilTestCase
{
    public function test_a_district_without_towns_is_not_listed_so_a_joint_district_shows_once()
    {
        $name = 'T قضاءي تجربة ' . uniqid();
        $withTowns = DB::table('electoral_districts')->insertGetId(['name' => $name, 'district_id' => 13, 'created_at' => now(), 'updated_at' => now()]);
        $empty = DB::table('electoral_districts')->insertGetId(['name' => $name, 'district_id' => 13, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('towns')->insert(['name' => 'T بلدة', 'electoral_district_id' => $withTowns, 'created_at' => now(), 'updated_at' => now()]);
        // these two tables are MyISAM: the test transaction does not undo the rows, so remove them ourselves
        $this->beforeApplicationDestroyed(function () use ($withTowns, $empty) {
            DB::table('towns')->where('electoral_district_id', $withTowns)->where('name', 'T بلدة')->delete();
            DB::table('electoral_districts')->whereIn('id', [$withTowns, $empty])->delete();
        });

        $list = json_decode(app(ApiController::class)->getElectoralDistricts(Request::create('/x', 'POST'))->getContent(), true);
        $ids = array_column($list, 'id');

        $this->assertContains($withTowns, $ids);
        $this->assertNotContains($empty, $ids);
        $this->assertCount(1, array_filter($list, fn ($d) => $d['name'] === $name));
    }
}
