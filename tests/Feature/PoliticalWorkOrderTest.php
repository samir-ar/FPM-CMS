<?php

namespace Tests\Feature;

use App\V2\PoliticalWorkDocument;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** CMS > Political data list: newest DOCUMENT DATE first across all categories (owner, 2026-12-16). */
class PoliticalWorkOrderTest extends CouncilTestCase
{
    // the table may not be rolled back by the test transaction (engine): remove our rows either way
    protected function tearDown(): void
    {
        \DB::table('political_work_documents')->where('title', 'like', 'T order%')->delete();
        parent::tearDown();
    }

    public function test_the_list_is_newest_document_date_first_whatever_the_category()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $old = PoliticalWorkDocument::create(['category' => 'takattol', 'title' => 'T order old', 'file_name' => 'a.pdf', 'document_date' => '2099-01-01', 'show_for_guest' => 1]);
        $mid = PoliticalWorkDocument::create(['category' => 'majlis_siyasi', 'title' => 'T order mid', 'file_name' => 'b.pdf', 'document_date' => '2099-06-01', 'show_for_guest' => 1]);
        $new = PoliticalWorkDocument::create(['category' => 'haya_siyasiya', 'title' => 'T order new', 'file_name' => 'c.pdf', 'document_date' => '2099-12-01', 'show_for_guest' => 1]);

        $res = $this->getJson(route('admin.political-work.index', [], false) . '?draw=1&start=0&length=10&order[0][column]=0&order[0][dir]=desc'
            . '&columns[0][data]=id&columns[0][name]=id&columns[0][searchable]=true&columns[0][orderable]=true'
            . '&columns[2][data]=title&columns[2][name]=title&columns[2][searchable]=true&columns[2][orderable]=true', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $ids = array_slice(array_column($res->json('data'), 'id'), 0, 3);
        $this->assertSame([$new->id, $mid->id, $old->id], $ids);
    }
}
