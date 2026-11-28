<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CandidatePageText;
use App\V2\CouncilCandidatePage;
use App\V2\CouncilNationalPoll;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// The candidates screen of a National Council poll: all candidates on one page, one page per candidate with the photo,
// a five-minute countdown and their text. The CMS form here sets each candidate's text and their place on this screen.
class CouncilCandidateScreenController extends Controller
{
    // The poll whose candidates a meeting's attendance board opens: the newest poll whose candidate pages have been saved,
    // otherwise the newest poll shown on the results page, otherwise the meeting's own poll. Only polls with candidates
    // picked from the member list count.
    public static function pollForMeeting(int $meetingId): ?CouncilNationalPoll
    {
        $withCandidates = fn() => CouncilNationalPoll::whereHas('questions.answers', fn($q) => $q->whereNotNull('member_id'))->orderByDesc('id');

        return $withCandidates()->whereIn('id', CouncilCandidatePage::query()->select('poll_id'))->first()
            ?? $withCandidates()->where('show_in_results', 1)->first()
            ?? $withCandidates()->where('meeting_id', $meetingId)->first();
    }

    // Member-list candidates of the poll in screen order: the saved number first, otherwise the order of the poll.
    public static function candidates(CouncilNationalPoll $poll): array
    {
        $saved = CouncilCandidatePage::where('poll_id', $poll->id)->get()->keyBy('member_id');

        return $poll->questions()->with(['answers' => fn($q) => $q->orderBy('id')])->orderBy('id')->get()
            ->flatMap(fn($q) => $q->answers)
            ->filter(fn($a) => !empty($a->member_id))
            ->unique(fn($a) => (string) $a->member_id)
            ->values()
            ->map(fn($a, $i) => [
                'id' => (string) $a->member_id,
                'name' => $a->answer,
                'position' => $i + 1,
                'screen_order' => optional($saved->get((string) $a->member_id))->screen_order,
                'content' => (string) optional($saved->get((string) $a->member_id))->content,
            ])
            ->sortBy(fn($c) => [$c['screen_order'] ?? 100000, $c['position']])
            ->values()->all();
    }

    public function screen(Request $request, $id)
    {
        $poll = CouncilNationalPoll::findOrFail($id);
        $meetingId = (int) $request->query('meeting');

        $data = [
            'title' => $poll->title,
            'candidates' => array_map(fn($c) => [
                'id' => $c['id'],
                'name' => $c['name'],
                'photo' => url('/api/v2/member-photo/' . rawurlencode($c['id'])),
                'pages' => CandidatePageText::parse($c['content']),
            ], self::candidates($poll)),
        ];

        return view('cms.national_council_poll.candidates_screen')->with([
            'data' => $data,
            // back to where it was opened from: a meeting's board, the Screens page, or the candidate pages form
            'backUrl' => $meetingId
                ? route('admin.council-meetings.board', $meetingId)
                : ($request->query('from') === 'screens'
                    ? route('admin.council-screens.index')
                    : CouncilScreensController::backUrl('admin.national-council-poll.progress', route('admin.national-council-poll.candidate-pages', $poll->id))),
        ]);
    }

    public function edit($id)
    {
        $poll = CouncilNationalPoll::findOrFail($id);

        return view('cms.national_council_poll.candidate_pages')->with([
            'layout' => 'layouts.cms',
            'poll' => $poll,
            'candidates' => self::candidates($poll),
        ]);
    }

    public function update(Request $request, $id)
    {
        $poll = CouncilNationalPoll::findOrFail($id);
        $request->validate([
            'order' => 'array',
            'order.*' => 'nullable|integer|min:1|max:999',
            'content' => 'array',
            'content.*' => 'nullable|string|max:20000',
        ]);

        DB::transaction(function () use ($request, $poll) {
            foreach (self::candidates($poll) as $c) {
                $order = $request->input('order.' . $c['id']);
                $content = trim((string) $request->input('content.' . $c['id']));
                CouncilCandidatePage::updateOrCreate(
                    ['poll_id' => $poll->id, 'member_id' => $c['id']],
                    ['screen_order' => $order !== null && $order !== '' ? (int) $order : null, 'content' => $content !== '' ? $content : null]
                );
            }
        });

        return redirect()->route('admin.national-council-poll.candidate-pages', $poll->id)->with('message', 'Candidate pages saved.');
    }
}
