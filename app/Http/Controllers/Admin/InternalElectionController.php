<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Traits\FormTrait;
use App\Http\Traits\FileTrait;
use DataTables;
use App\V2\InternalElection;
use App\V2\ElectionState;
use App\V2\InternalElectionCandidate;
use App\V2\InternalElectionVote;
use App\V2\InternalElectionPermission;
use App\V2\InternalElectionVoterViewer;
use App\V2\InternalElectionDistrictVotingSetting;
use App\V2\FpmUser;
use App\V2\AppUser;
use App\Imports\InternalElectionAllowedVotersImport;
use App\Exports\AllowedToVoteTemplateExport;
use App\Exports\InternalElectionVotesExport;
use App\Exports\InternalElectionProgressByDistrictExport;
use App\Exports\InternalElectionProgressByTownExport;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Http\Repositories\V2\FpmApisRepository;

class InternalElectionController extends Controller
{
    use FormTrait;
    use FileTrait;
    use \App\Http\Traits\DistrictMatchingTrait;
    use \App\Http\Traits\AppRegisteredVotersTrait;
    public function index(Request $request){

        if($request->ajax()) {
            $data =  InternalElection::all();


            return DataTables::of($data)


            ->addColumn('title', function($row){
                return "<a href='".route('admin.internal-election-candidates.index',$row->id)."'>".
                   $row->title
                ."</a>";
            })

            ->addColumn('status', function($row){
                return "<button id='{$row->id}' class='publish btn ".(($row->is_active)?'btn-success':'')."'> publish </button>";
            })

            ->addColumn('closes', function($row){
                $value = $row->closes_at ? \Carbon\Carbon::parse($row->closes_at)->format('Y-m-d\TH:i') : '';
                return "<div style='display:flex; gap:6px; align-items:center;'>".
                    "<input type='datetime-local' class='form-control election-closes-at-input' style='width:200px' value='{$value}' data-id='{$row->id}'>".
                    "<button class='btn btn-primary btn-sm save-closes-at-row-btn' data-id='{$row->id}'>Save</button>".
                    "</div>";
            })

            ->addColumn('action', function($row){
                return "<a class='edit-link' href='" . route('admin.internal-election.edit', $row->id) . "'>".
                    '<i class="fa fa-edit" aria-hidden="true"></i></a>'.
                    "<a data-toggle='modal' class='delete-link' href='#deleteModal' id='" .route('admin.internal-election.destroy', $row->id) . "'>".
                    "<i class='fa fa-trash' style='color: red;' aria-hidden='true'></i></a>";
            })

            ->rawColumns(['title','status','closes','action'])

            ->make(true);
        }


        return view('components.table_ajax')->with([
            'layout'    => 'layouts.cms',
            'pageTitle'	=> 'Internal Election'.((request()->query('type'))?" - ".ucfirst(request()->query('type')):""),
            'table_title' => '',
            'scripts' => ['/js/internal-election.js'],
            'slug'		=> 'Archives',
            'custom_btn' => "<a href='" . route('admin.internal-election.create') ."' class='btn btn-primary'>Add Election</a>",
            'headers'	=> ['id','Title', 'Status', 'Closes at', 'Action'],
            'action' => route('admin.internal-election.index'),
            'columns' => json_encode([
                ['data' => 'id', 'name' => 'id'],
                ['data' =>  'title', 'name'=> 'title'],
                ['data' => 'status', 'name' => 'status', 'searchable' => false, 'sortable' => false],
                ['data' => 'closes', 'name' => 'closes', 'searchable' => false, 'sortable' => false],
                ['data' => 'action', 'name' => 'action', 'searchable' => false, 'sortable' => false],
            ]),
        ]);
    }


    public function publish($id , Request $request){
        $internal = InternalElection::find($id);
        $internal->is_active = !$internal->is_active;
        $internal->save();
        return response()->json(['message',"Succedd"]);
    }

    public function updateClosesAt(Request $request, $id){
        $this->validate($request, [
            'closes_at' => 'nullable|date',
        ]);

        $internal = InternalElection::find($id);
        if(!$internal){
            return response()->json(['message' => 'Election not found'], 404);
        }

        $internal->closes_at = request('closes_at') ? Carbon::parse(request('closes_at'))->toDateTimeString() : null;
        $internal->save();

        return response()->json(['message' => 'Closing time updated']);
    }


    public function downloadAllowedVotersTemplate(){
        return Excel::download(new AllowedToVoteTemplateExport(), 'allowed_to_vote_template.xlsx');
    }

    public function create(Request $request){

        return view('components.form')->with([
            'layout'         => 'layouts.cms',
            'pageTitle'		=> 'Add a new Election',
            'method'		=> 'post',
            'form_action'	=> route('admin.internal-election.store'),

            'boxes' => [
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-default',
                    'box-header' => 'Info',
                    'form_fields' => [
                        $this->drawHtml('small_text', 'عنوان الانتخابات', 'title', '', null, '', 'col-md-12 required right-to-left'),
                        $this->drawHtml('date-time-picker', 'موعد إقفال التصويت (اختياري)', 'closes_at', '', null, '', 'col-md-6'),
                        $this->drawHtml('checkbox', 'Require selfie verification to vote', 'requires_selfie', false, null, '', 'col-md-12'),
                        $this->drawHtml('checkbox', 'Voter list visible to candidates/granted viewers', 'voter_list_visible', true, null, '', 'col-md-12'),
                    ],
                ],
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-primary',
                    'box-header' => 'Permissions',
                    'form_fields' => [
                        $this->drawHtml('file', 'List of permitted voters', 'excel', '', null, '', 'col-md-12'),
                        "<p>The excel structure should be as following: | FPM ID | — <a href='" . route('admin.internal-election.import-allowed-voters-template') . "'>Download template</a>. Can also be added later from Edit.</p>",
                    ],
                ],
            ]
        ]);
    }

    public function store(Request $request){
        $this->validate($request, [
            'title' => 'required',
            'closes_at' => 'nullable|date',
            'excel' => 'nullable|mimes:xlsx,csv,xls',
        ]);

        $internal = new InternalElection();

        $internal->is_active = false;
        $internal->title = request('title');
        $internal->closes_at = request('closes_at') ? Carbon::parse(request('closes_at'))->toDateTimeString() : null;
        $internal->requires_selfie = request('requires_selfie') ? true : false;
        $internal->voter_list_visible = request('voter_list_visible') ? true : false;

        $internal->save();

        if ($request->excel) {
            Excel::import(new InternalElectionAllowedVotersImport($internal->id), $request->excel);
        }

        return redirect(route('admin.internal-election.index'))->with('message', 'Election has been created successfully');
    }

    public function edit($id, Request $request){
        $internal = InternalElection::find($id);
        if (!$internal) {
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        return view('components.form')->with([
            'layout'         => 'layouts.cms',
            'pageTitle'		=> 'Edit Election',
            'method'		=> 'update',
            'form_action'	=> route('admin.internal-election.update', $id),
            'scripts'		=> ['/js/internal-election.js'],

            'boxes' => [
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-default',
                    'box-header' => 'Info',
                    'form_fields' => [
                        $this->drawHtml('small_text', 'عنوان الانتخابات', 'title', $internal->title, null, '', 'col-md-12 required right-to-left'),
                        $this->drawHtml('date-time-picker', 'موعد إقفال التصويت (اختياري)', 'closes_at', $internal->closes_at ? Carbon::parse($internal->closes_at)->format('Y-m-d\TH:i') : '', null, '', 'col-md-6'),
                        $this->drawHtml('checkbox', 'Require selfie verification to vote', 'requires_selfie', $internal->requires_selfie, null, '', 'col-md-12'),
                        $this->drawHtml('checkbox', 'Voter list visible to candidates/granted viewers', 'voter_list_visible', $internal->voter_list_visible, null, '', 'col-md-12'),
                    ],
                ],
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-primary',
                    'box-header' => 'Permissions',
                    'form_fields' => [
                        $this->drawHtml('file', 'List of permitted voters', 'excel', '', null, '', 'col-md-12'),
                        "<p>Uploading a new file adds its members to the current list below — it does not remove anyone already permitted, even if they're missing from the new file. The excel structure should be as following: | FPM ID | — <a href='" . route('admin.internal-election.import-allowed-voters-template') . "'>Download template</a>.</p>",
                    ],
                ],
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-primary',
                    'box-header' => 'Permitted',
                    'form_fields' => [
                        "<p><a href='" . route('admin.internal-election.voter-viewers', $id) . "' class='btn btn-default btn-sm'>Manage extra voter-list viewers (non-candidates)</a></p>",
                        "<div class='form-group col-md-12' style='margin-bottom:20px;'>" .
                            "<label>Add a single voter by Member ID</label>" .
                            "<div style='display:flex; gap:8px; max-width:420px;'>" .
                                "<input type='text' id='addSingleVoterMemberId' class='form-control' placeholder='Member ID'>" .
                                "<button type='button' id='addSingleVoterSearchBtn' class='btn btn-default' style='white-space:nowrap;' data-election-id='{$id}'>Search</button>" .
                            "</div>" .
                            "<div id='addSingleVoterResult' style='margin-top:8px;'></div>" .
                        "</div>",
                        $this->getPermittedTable($id),
                    ],
                ],
            ]
        ]);
    }

    public function update($id, Request $request){
        $this->validate($request, [
            'title' => 'required',
            'closes_at' => 'nullable|date',
            'excel' => 'nullable|mimes:xlsx,csv,xls',
        ]);

        $internal = InternalElection::find($id);
        if (!$internal) {
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        $internal->title = request('title');
        $internal->closes_at = request('closes_at') ? Carbon::parse(request('closes_at'))->toDateTimeString() : null;
        $internal->requires_selfie = request('requires_selfie') ? true : false;
        $internal->voter_list_visible = request('voter_list_visible') ? true : false;
        $internal->save();

        if ($request->excel) {
            // Full replace, not a merge — matches National Council Poll's
            // re-upload behavior.
            InternalElectionPermission::where('election_id', $internal->id)->delete();
            Excel::import(new InternalElectionAllowedVotersImport($internal->id), $request->excel);
        }

        return redirect(route('admin.internal-election.index'))->with('message', 'Election has been updated successfully');
    }

    // Look up a member by FPM ID without adding them yet - the admin sees
    // the real name and current permitted status first, then confirms via
    // addSinglePermittedVoter() below.
    public function lookupSinglePermittedVoter(Request $request, $id){
        $election = InternalElection::find($id);
        if (!$election) {
            return response()->json(['error' => 'Election not found'], 404);
        }

        $memberId = \App\Support\MemberId::normalize($request->input('member_id'));
        if ($memberId === '' || !ctype_digit($memberId)) {
            return response()->json(['error' => 'Enter a valid numeric Member ID'], 422);
        }

        $fpmUser = FpmUser::where('MemberId', $memberId)->first(['MemberId', 'UserFullName']);
        if (!$fpmUser) {
            return response()->json(['error' => 'No FPM member found with that ID'], 404);
        }

        // Leading-zero tolerant, same reasoning as canIVote() in
        // ApiController — an existing permission row may have been
        // imported with a different zero-padding than this lookup's ID.
        $alreadyPermitted = InternalElectionPermission::where('election_id', $election->id)
            ->where(function ($q) use ($memberId) {
                $q->where('member_id', $memberId)
                    ->orWhere('member_id', '0' . $memberId)
                    ->orWhere('member_id', ltrim($memberId, '0'));
            })
            ->exists();

        return response()->json([
            'name' => $fpmUser->UserFullName,
            'member_id' => $memberId,
            'already_permitted' => $alreadyPermitted,
        ]);
    }

    // Adds one member to the permitted-voters list without needing a full
    // Excel re-upload (which replaces the whole list - see update() above).
    // Called after lookupSinglePermittedVoter() above confirms the real name.
    public function addSinglePermittedVoter(Request $request, $id){
        $election = InternalElection::find($id);
        if (!$election) {
            return response()->json(['error' => 'Election not found'], 404);
        }

        $memberId = \App\Support\MemberId::normalize($request->input('member_id'));
        if ($memberId === '' || !ctype_digit($memberId)) {
            return response()->json(['error' => 'Enter a valid numeric Member ID'], 422);
        }

        $fpmUser = FpmUser::where('MemberId', $memberId)->first(['MemberId', 'UserFullName']);
        if (!$fpmUser) {
            return response()->json(['error' => 'No FPM member found with that ID'], 404);
        }

        $permission =InternalElectionPermission::firstOrCreate([
            'election_id' => $election->id,
            'member_id' => $memberId,
        ]);

        return response()->json([
            'name' => $fpmUser->UserFullName,
            'member_id' => $memberId,
            'already_existed' => !$permission->wasRecentlyCreated,
        ]);
    }

    // Removes one member from the permitted-voters list - the only way to
    // remove a single person without a full Excel re-upload (which
    // replaces everyone, see update() above).
    public function removePermittedVoter($id, $permissionId){
        $permission = InternalElectionPermission::where('election_id', $id)->where('id', $permissionId)->first();
        if (!$permission) {
            return response()->json(['error' => 'Permitted voter not found'], 404);
        }

        $permission->delete();

        return response()->json(['success' => true]);
    }

    private function getPermittedTable($electionId){
        // A real election can have thousands of permitted voters (e.g.
        // ~15,000 for the Nov 2026 internal election) - paginated (25/page)
        // via a plain query-string page param + prev/next links, same
        // zero-JS convention as the results report's district filter,
        // rather than loading every row into one giant inline table.
        $page = max(1, (int) request('permitted_page', 1));
        $perPage = 25;
        $search = trim((string) request('permitted_search', ''));

        $query = InternalElectionPermission::where('election_id', $electionId);
        if ($search !== '') {
            $query->where('member_id', 'like', '%' . $search . '%');
        }

        $listPermissions = $query->orderBy('id')
            ->paginate($perPage, ['*'], 'permitted_page', $page);

        // Joining directly to app_users on member_id fans one permission
        // row out into several displayed rows whenever a member has more
        // than one app_users account (a known, separate duplicate-accounts
        // issue) — look names up separately instead, one per member_id.
        // app_users only has a row for someone who has actually opened the
        // app at least once, so a permitted voter who never has shows no
        // name there even though they're a completely valid member — fall
        // back to fpm_users (the full, TWH-synced membership list) for
        // those.
        $memberIds = $listPermissions->pluck('member_id');

        $names = AppUser::whereIn('member_id', $memberIds)
            ->get(['member_id', 'name'])
            ->unique('member_id')
            ->keyBy('member_id')
            ->map(fn($u) => $u->name);

        $missingIds = $memberIds->diff($names->keys());
        if ($missingIds->isNotEmpty()) {
            $fpmNames = \DB::table('fpm_users')
                ->whereIn('MemberId', $missingIds)
                ->pluck('UserFullName', 'MemberId');
            $names = $names->union($fpmNames);
        }

        // A real <form> here would nest inside this page's outer edit-form
        // (invalid HTML) - navigate via JS instead of a real GET form submit.
        $searchParams = request()->except(['permitted_page', 'permitted_search']);
        $searchUrlBase = request()->url() . (empty($searchParams) ? '' : '?' . http_build_query($searchParams));
        $html = "<div style='display:flex; gap:8px; max-width:420px; margin-bottom:12px;'>";
        $html .= "<input type='text' id='permittedSearchInput' class='form-control' placeholder='Search by Member ID' value='" . e($search) . "'>";
        $html .= "<button type='button' class='btn btn-default permitted-search-btn' style='white-space:nowrap;' data-url='{$searchUrlBase}'>Search</button>";
        if ($search !== '') {
            $html .= "<a href='{$searchUrlBase}' class='btn btn-default' style='white-space:nowrap;'>Clear</a>";
        }
        $html .= "</div>";

        $html .= "<p class='text-muted'>" . $listPermissions->total() . " permitted voter(s) total" . ($search !== '' ? ' (filtered)' : '') . ".</p>";
        $html .= "<table class='table table-striped table-dark'>";
        $html .= "<thead><tr><th scope='col'>Member Id</th><th scope='col'>Name</th><th scope='col'>Action</th></tr></thead><tbody id='permittedVotersTbody'>";

        foreach ($listPermissions as $permission) {
            $html .= "<tr data-permission-id='{$permission->id}'>";
            $html .= "<td>" . $permission->member_id . "</td>";
            $html .= "<td>" . ($names->get($permission->member_id) ?? '') . "</td>";
            $html .= "<td><a href='#' class='remove-permitted-voter-link' data-election-id='{$electionId}' data-permission-id='{$permission->id}'><i class='fa fa-trash' style='color:red;' aria-hidden='true'></i></a></td>";
            $html .= "</tr>";
        }

        $html .= "</tbody></table>";
        $html .= $this->buildPermittedPaginationLinks($listPermissions, $page);

        return $html;
    }

    private function buildPermittedPaginationLinks($paginator, $page){
        $lastPage = $paginator->lastPage();
        if ($lastPage <= 1) {
            return '';
        }

        $baseParams = request()->except('permitted_page');
        $urlFor = function ($p) use ($baseParams) {
            return request()->url() . '?' . http_build_query(array_merge($baseParams, ['permitted_page' => $p])) . '#permitted-voters';
        };

        $html = "<div id='permitted-voters' style='display:flex;gap:10px;align-items:center;margin-top:8px;'>";

        if ($page > 1) {
            $html .= "<a class='btn btn-default btn-sm' href='" . $urlFor($page - 1) . "'>&laquo; Previous</a>";
        }

        $html .= "<span>Page {$page} of {$lastPage}</span>";

        if ($page < $lastPage) {
            $html .= "<a class='btn btn-default btn-sm' href='" . $urlFor($page + 1) . "'>Next &raquo;</a>";
        }

        $html .= "</div>";

        return $html;
    }

    public function destroy($id){

        $election = InternalElection::find($id);
        if(!$election){
            return back()->withErrors('Election not found');
        }

        // An election that is live cannot be deleted by accident: switch it off first.
        if($election->is_active){
            return back()->withErrors('This election is active. Deactivate it first, then delete it.');
        }

        // Only MARKS the election as deleted: it disappears from the CMS list and from the app, but the election,
        // its candidates and every vote stay in the database.
        $election->delete();
        return back()->with('message', 'Election deleted. Its data (candidates and votes) is kept in the database.');
    }

    // Lets a non-candidate (e.g. campaign/party staff) see one district's
    // voters, same scope a candidate running in that district gets - own
    // dedicated page rather than embedded in the main Edit form, since
    // that form already submits as one whole page and can't contain its
    // own nested add/remove forms.
    public function voterViewers($id)
    {
        $election = InternalElection::find($id);
        if (!$election) {
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        $viewers = InternalElectionVoterViewer::where('election_id', $id)
            ->with('electionState')
            ->orderBy('id')
            ->get();

        $memberIds = $viewers->pluck('member_id');
        $appUserNames = AppUser::whereIn('member_id', $memberIds)->pluck('name', 'member_id');
        $fpmNames = FpmUser::whereIn('MemberId', $memberIds)->pluck('UserFullName', 'MemberId');

        $viewers->each(function ($v) use ($appUserNames, $fpmNames) {
            $v->resolved_name = $appUserNames->get($v->member_id) ?? $fpmNames->get($v->member_id) ?? null;
        });

        $states = ElectionState::orderBy('name')->get();

        return view('internal-election.voter-viewers', compact('election', 'viewers', 'states'))->with([
            'layout' => 'layouts.cms',
            'pageTitle' => 'Voter-List Viewers',
        ]);
    }

    public function addVoterViewer($id, Request $request)
    {
        $this->validate($request, [
            'member_id' => 'required',
            'election_state_id' => 'required|exists:election_states,id',
        ]);

        $memberId = \App\Support\MemberId::normalize(request('member_id'));

        $fpmUser = FpmUser::where('MemberId', $memberId)->first();
        if (!$fpmUser) {
            return back()->withErrors('No member found with FPM ID ' . $memberId);
        }

        InternalElectionVoterViewer::firstOrCreate([
            'election_id' => $id,
            'member_id' => $memberId,
            'election_state_id' => request('election_state_id'),
        ]);

        return redirect(route('admin.internal-election.voter-viewers', $id))
            ->with('message', $fpmUser->UserFullName . ' can now see that district\'s voters for this election');
    }

    public function removeVoterViewer($id, $viewerId)
    {
        InternalElectionVoterViewer::where('id', $viewerId)->where('election_id', $id)->delete();

        return redirect(route('admin.internal-election.voter-viewers', $id))
            ->with('message', 'Removed');
    }

    // Lets an admin set a custom display order for districts (not scoped
    // to one election - a district's position is the same everywhere it's
    // used), consumed by the candidates list's "group by district, then by
    // age" view. Not tied to a specific $id since it's a global setting.
    public function statesOrder()
    {
        $states = ElectionState::orderByRaw('display_order IS NULL, display_order asc')
            ->orderBy('name')
            ->get();

        return view('internal-election.states-order', compact('states'));
    }

    public function updateStatesOrder(Request $request)
    {
        $orders = (array) $request->input('order', []);

        foreach ($orders as $stateId => $order) {
            ElectionState::where('id', $stateId)->update([
                'display_order' => ($order === '' || $order === null) ? null : (int) $order,
            ]);
        }

        return redirect(route('admin.internal-election.states-order'))
            ->with('message', 'District order updated');
    }

    // --- Results / Votes-Report OTP lock ---
    // An extra gate on top of page-perm:57,view, scoped to only the results
    // tally and the "who voted for whom" report - these are the two pages
    // that let anyone logged into the admin panel (regardless of which
    // Profile they're on, including the shared Super Admin account) see who
    // is winning and who voted for whom, with no restriction today on
    // whether the election is even still open. The code is sent only to one
    // hardcoded number (config('app.internal_election_results_otp_phone')),
    // so holding the admin password alone is no longer enough to reach
    // these two pages.
    const RESULTS_OTP_SESSION_KEY = 'ie_results_otp_verified_until';
    const RESULTS_OTP_WINDOW_MINUTES = 5;

    public function resultsOtpForm(Request $request)
    {
        $intended = $request->query('intended', route('admin.internal-election.index'));
        session(['ie_results_otp_intended' => $intended]);

        $codeSentAt = Cache::get($this->resultsOtpCacheKey() . ':sent_at');

        return view('internal-election.results-otp', [
            'layout' => 'layouts.cms',
            'pageTitle' => 'Verification Required',
            'codeSentAt' => $codeSentAt,
        ]);
    }

    public function sendResultsOtp(Request $request)
    {
        $throttleKey = 'ie-results-otp-send:' . $request->ip();
        if (Cache::has($throttleKey)) {
            return back()->withErrors('Please wait a minute before requesting another code.');
        }
        Cache::put($throttleKey, true, now()->addSeconds(60));

        $phone = config('app.internal_election_results_otp_phone');
        if (!$phone) {
            Log::warning('ie_results_otp_phone_not_configured');
            return back()->withErrors('OTP phone number is not configured.');
        }

        $code = (string) random_int(100000, 999999);
        // Encrypted at rest (APP_KEY-based, Laravel's encrypt()/decrypt())
        // rather than stored as a plain digit string - the file cache
        // driver writes this to a flat file under storage/framework/cache,
        // and whoever has shell access to the server (not just DB access)
        // could otherwise just cat it during the short window it's valid.
        Cache::put($this->resultsOtpCacheKey(), encrypt($code), now()->addMinutes(5));
        Cache::put($this->resultsOtpCacheKey() . ':sent_at', now(), now()->addMinutes(5));

        try {
            app(FpmApisRepository::class)->sendSMS([
                'phone_number' => $phone,
                'message' => 'FPM Election Results code: ' . $code,
            ]);
        } catch (\Throwable $e) {
            // The SMS provider often answers with a connection error AFTER it has sent the text, so the code (stored
            // above) stays valid: tell the admin to look at the phone instead of showing a red failure. The provider's
            // address (it carries the login) is masked before it goes to the log.
            Log::info('ie_results_otp_sms_failed', ['error' => substr(preg_replace('/(password|username)=[^&\s]*/i', '$1=***', $e->getMessage()), 0, 200)]);
            return back()->with('message', 'The SMS provider did not confirm. The code may still have arrived: check the phone before asking again.');
        }

        Log::info('ie_results_otp_sent', [
            'admin_id' => auth('admin')->id(),
            'ip' => $request->ip(),
        ]);

        return back()->with('message', 'A code was sent.');
    }

    public function verifyResultsOtp(Request $request)
    {
        $this->validate($request, ['code' => 'required|string']);

        $encrypted = Cache::get($this->resultsOtpCacheKey());
        $expected = null;
        if ($encrypted) {
            try {
                $expected = decrypt($encrypted);
            } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
                $expected = null;
            }
        }

        if (!$expected || !hash_equals($expected, trim($request->input('code')))) {
            Log::warning('ie_results_otp_failed_attempt', [
                'admin_id' => auth('admin')->id(),
                'ip' => $request->ip(),
            ]);
            return back()->withErrors('Incorrect or expired code.');
        }

        Cache::forget($this->resultsOtpCacheKey());
        session([self::RESULTS_OTP_SESSION_KEY => now()->addMinutes(self::RESULTS_OTP_WINDOW_MINUTES)]);

        Log::info('ie_results_otp_verified', [
            'admin_id' => auth('admin')->id(),
            'ip' => $request->ip(),
        ]);

        $intended = session('ie_results_otp_intended', route('admin.internal-election.index'));
        return redirect($intended);
    }

    private function resultsOtpCacheKey(): string
    {
        return 'ie-results-otp:' . session()->getId();
    }


    // Per-voter dispute review — not a tally, individual rows with the
    // selfie captured at vote time next to the voter's real on-file photo.
    // Shows real voters' faces tied to their vote, so nothing is listed
    // until a specific district is picked rather than dumping every vote
    // in the election at once.
    public function votes($id, Request $request){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        $stateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');

        $allStates = ElectionState::whereIn('id', $stateIds)->orderBy('name')->get();

        $selectedStateId = request()->filled('state_id') ? (int) request('state_id') : null;

        // '__unspecified__' (not plain '') is the "no town on file" sentinel
        // - an empty-string query value is indistinguishable from "town"
        // simply being absent once it round-trips through an HTML <select>,
        // so it can't double as both "no filter" and "filter to blank town".
        $townParam = request()->query('town');
        $selectedTown = null;
        if ($townParam === '__unspecified__') {
            $selectedTown = '';
        } elseif ($townParam !== null && $townParam !== '') {
            $selectedTown = $townParam;
        }

        // Fraud signal: the same device used to cast votes for more than one
        // distinct member, anywhere in this election - not scoped to the
        // currently selected district, since the whole point is catching
        // reuse an admin browsing one district at a time would never see.
        $suspiciousDeviceIds = \DB::table('internal_election_votes')
            ->where('internal_election_id', $election->id)
            ->whereNotNull('device_id')
            ->groupBy('device_id')
            ->havingRaw('COUNT(DISTINCT user_id) > 1')
            ->pluck('device_id');

        // Same check on the phone's own hardware id: it survives a reinstall of the app, so a phone cannot hide
        // behind the fresh installation id a reinstall gives it.
        $suspiciousHardwareIds = \DB::table('internal_election_votes')
            ->where('internal_election_id', $election->id)
            ->whereNotNull('hardware_id')
            ->groupBy('hardware_id')
            ->havingRaw('COUNT(DISTINCT user_id) > 1')
            ->pluck('hardware_id');

        $onlyDuplicateDevices = request()->boolean('only_duplicate_devices');

        $votes = collect();
        $towns = collect();
        if ($selectedStateId) {
            $votes = InternalElectionVote::with(['user', 'candidate'])
                ->where('internal_election_id', $election->id)
                ->whereHas('candidate.electionStates', function($q) use ($selectedStateId){
                    $q->where('election_states.id', $selectedStateId);
                })
                ->orderBy('voted_at', 'desc')
                ->get();

            // Town lives on fpm_users, not app_users - AppUser has no direct
            // relation to FpmUser in this codebase, so it's bulk-fetched and
            // attached here instead.
            $memberIds = $votes->pluck('user.member_id')->filter()->unique();
            // Leading-zero tolerant (app_users.member_id may have a 0 that
            // fpm_users.MemberId doesn't): look up both forms, key stripped.
            $lookupIds = $memberIds->merge($memberIds->map(fn($i) => ltrim((string) $i, '0')))->unique()->values();
            $townByMember = \DB::table('fpm_users')
                ->whereIn('MemberId', $lookupIds)
                ->get(['MemberId', 'town'])
                ->pluck('town', 'MemberId')
                ->mapWithKeys(fn($town, $mid) => [ltrim((string) $mid, '0') => $town]);

            $votes->each(function ($vote) use ($townByMember) {
                $vote->voter_town = $vote->user ? ($townByMember[ltrim((string) $vote->user->member_id, '0')] ?? null) : null;
            });

            // Full district scope (before the town filter itself is
            // applied), so the dropdown always offers every town that
            // actually has a vote here, not just whatever survived the
            // currently-selected town.
            $towns = $votes->pluck('voter_town')->filter()->unique()->sort()->values();

            if ($selectedTown !== null) {
                $votes = $votes->filter(
                    fn($v) => $selectedTown === '' ? !$v->voter_town : $v->voter_town === $selectedTown
                )->values();
            }

            if ($onlyDuplicateDevices) {
                $votes = $votes->filter(
                    fn($v) => ($v->device_id && $suspiciousDeviceIds->contains($v->device_id))
                        || ($v->hardware_id && $suspiciousHardwareIds->contains($v->hardware_id))
                )->values();
            }
        }

        return view('internal-election.votes', compact('election', 'allStates', 'selectedStateId', 'towns', 'selectedTown', 'votes', 'suspiciousDeviceIds', 'suspiciousHardwareIds', 'onlyDuplicateDevices'))
            ->with('pageTitle', 'Vote Dispute Review - ' . $election->title);
    }

    // Full per-voter report across every district at once — who voted for
    // whom, when, and their district/town. Deliberately not linked from
    // any sidebar menu or the election's edit page, reached only via
    // direct URL, same convention as the Vote Dispute Review page above.
    public function votesReport($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        // Same row-building the Excel export uses, so the page and the
        // download always show exactly the same data (before any
        // filter/sort/pagination below is applied on top of it).
        $allVotes = (new InternalElectionVotesExport($election->id))->collection();

        $stateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');
        $allStates = ElectionState::whereIn('id', $stateIds)->orderBy('name')->get();

        $selectedStateId = request()->filled('state_id') ? (int) request('state_id') : null;
        $selectedStateName = $selectedStateId ? optional($allStates->firstWhere('id', $selectedStateId))->name : null;

        // '__unspecified__' (not plain '') is the "no town on file" sentinel
        // - same convention as the Vote Dispute Review page's town filter.
        $townParam = request()->query('town');
        $selectedTown = null;
        if ($townParam === '__unspecified__') {
            $selectedTown = '';
        } elseif ($townParam !== null && $townParam !== '') {
            $selectedTown = $townParam;
        }

        $filtered = $allVotes;
        if ($selectedStateName !== null) {
            // districtMatchesAnyState(), not a plain ==, since
            // fpm_users.district free text doesn't always match
            // election_states.name exactly (see DistrictMatchingTrait).
            $filtered = $filtered->filter(fn($v) => $this->districtMatchesAnyState($v->district, [$selectedStateName]))->values();
        }

        // Town options reflect the district-filtered scope (or everyone, if
        // no district is selected yet), same convention as Vote Dispute
        // Review - so the dropdown never offers a town with zero rows here.
        $towns = $filtered->pluck('town')->filter()->unique()->sort()->values();

        // Candidate options follow the same district-filtered scope.
        $candidates = $filtered->pluck('candidate_name')->filter()->unique()->sort()->values();
        $selectedCandidate = request()->filled('candidate') ? (string) request('candidate') : null;

        if ($selectedTown !== null) {
            $filtered = $filtered->filter(
                fn($v) => $selectedTown === '' ? !$v->town : $v->town === $selectedTown
            )->values();
        }

        if ($selectedCandidate !== null) {
            $filtered = $filtered->filter(fn($v) => $v->candidate_name === $selectedCandidate)->values();
        }

        $sortDir = request('sort') === 'asc' ? 'asc' : 'desc';
        $filtered = $sortDir === 'asc'
            ? $filtered->sortBy('voted_at')->values()
            : $filtered->sortByDesc('voted_at')->values();

        // Plain query-string page param + prev/next links, same zero-JS
        // pagination convention as getPermittedTable() above - a real
        // election can have thousands of votes.
        $page = max(1, (int) request('page', 1));
        $perPage = 50;
        $votes = new \Illuminate\Pagination\LengthAwarePaginator(
            $filtered->forPage($page, $perPage),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return view('internal-election.votes-report', compact('election', 'votes', 'allStates', 'selectedStateId', 'towns', 'selectedTown', 'sortDir', 'candidates', 'selectedCandidate'))
            ->with('pageTitle', 'Votes Report - ' . $election->title);
    }

    public function exportVotesReport($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        // Honor the web page's filters when the export link carries them
        // (state_id / town / candidate); with none, every vote is exported.
        $rows = (new InternalElectionVotesExport($election->id))->collection();

        if (request()->filled('state_id')) {
            $stateName = optional(ElectionState::find((int) request('state_id')))->name;
            if ($stateName !== null) {
                $rows = $rows->filter(fn($v) => $this->districtMatchesAnyState($v->district, [$stateName]))->values();
            }
        }
        $townParam = request()->query('town');
        if ($townParam === '__unspecified__') {
            $rows = $rows->filter(fn($v) => !$v->town)->values();
        } elseif ($townParam !== null && $townParam !== '') {
            $rows = $rows->filter(fn($v) => $v->town === $townParam)->values();
        }
        if (request()->filled('candidate')) {
            $rows = $rows->filter(fn($v) => $v->candidate_name === (string) request('candidate'))->values();
        }

        return Excel::download(new InternalElectionVotesExport($election->id, $rows), 'votes-report-' . $election->id . '.xlsx');
    }

    public function progress($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        $allPermittedMemberIds = InternalElectionPermission::where('election_id', $id)
            ->pluck('member_id')->filter()->unique()->values();

        // Scope every figure on this page - the summary tiles too, not just
        // the per-district table - to permitted voters whose own
        // fpm_users.district actually matches one of this election's
        // candidate districts (districtMatchesAnyState, shared with
        // InternalElectionCandidatesController). A permitted voter whose
        // district has no candidate running can't actually vote, so
        // counting them anywhere on this page only inflates "remaining"/
        // deflates turnout for people who were never really part of this
        // election to begin with.
        $districtByMember = \DB::table('fpm_users')
            ->whereIn('MemberId', $allPermittedMemberIds)
            ->pluck('district', 'MemberId');

        $stateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');
        $electionStateNames = ElectionState::whereIn('id', $stateIds)->pluck('name')->toArray();

        $permittedMemberIds = $allPermittedMemberIds->filter(function ($memberId) use ($districtByMember, $electionStateNames) {
            $district = $districtByMember->get($memberId) ?: 'بدون دائرة';
            return $this->districtMatchesAnyState($district, $electionStateNames);
        })->values();
        $totalPermitted = $permittedMemberIds->count();

        $votedMemberIds = InternalElectionVote::with('user')
            ->where('internal_election_id', $id)
            ->get()
            ->pluck('user.member_id')
            ->filter()
            ->map(fn($id) => ltrim((string) $id, '0'))
            ->unique();

        // member_id compared with leading zeros stripped on both sides (the
        // app's own vote check does the same) - app_users.member_id can carry
        // a leading 0 the permitted list doesn't, which used to hide ~35 voters.
        $votedLookup = $votedMemberIds->flip();
        $totalVoted = $permittedMemberIds->filter(fn($m) => $votedLookup->has(ltrim((string) $m, '0')))->count();
        $totalRemaining = $totalPermitted - $totalVoted;
        $overallTurnout = $totalPermitted > 0 ? round($totalVoted / $totalPermitted * 100, 1) : 0;

        // Per-district breakdown - $permittedMemberIds is already scoped to
        // election districts above, so every member here belongs in it.
        $votedSet = $votedMemberIds->flip();

        $districtStats = [];
        foreach ($permittedMemberIds as $memberId) {
            $district = $districtByMember->get($memberId) ?: 'بدون دائرة';
            if (!isset($districtStats[$district])) {
                $districtStats[$district] = ['permitted' => 0, 'voted' => 0];
            }
            $districtStats[$district]['permitted']++;
            if ($votedSet->has(ltrim((string) $memberId, '0'))) {
                $districtStats[$district]['voted']++;
            }
        }

        $districtRows = collect($districtStats)->map(function ($stats, $district) {
            return [
                'district' => $district,
                'permitted' => $stats['permitted'],
                'voted' => $stats['voted'],
                'remaining' => $stats['permitted'] - $stats['voted'],
                'turnout' => $stats['permitted'] > 0 ? round($stats['voted'] / $stats['permitted'] * 100, 1) : 0,
            ];
        })->sortByDesc('turnout')->values(); // highest turnout first

        // Live pace: votes cast per hour, for the trend chart.
        $hourly = InternalElectionVote::where('internal_election_id', $id)
            ->whereNotNull('voted_at')
            ->get()
            ->groupBy(fn($vote) => Carbon::parse($vote->voted_at)->format('Y-m-d H:00'))
            ->map->count()
            ->sortKeys();

        // Second block: same figures against only the permitted voters who
        // are registered and logged in to the app (AppRegisteredVotersTrait).
        $appStats = $this->appRegisteredStats($permittedMemberIds, $districtByMember, $votedMemberIds, $votedSet);

        return view('internal-election.progress', compact(
            'election', 'totalPermitted', 'totalVoted', 'totalRemaining', 'overallTurnout', 'districtRows', 'hourly'
        ))->with($appStats)->with('pageTitle', 'Election Progress - ' . $election->title);
    }

    // Town-level drill-down for one district within the progress dashboard
    // (AJAX, feeds the modal opened by clicking a district row). Same
    // permitted/voted/turnout logic as progress(), scoped to permitted
    // voters whose raw fpm_users.district matches the clicked district
    // exactly - same value that produced that district's row in the
    // first place, so this is always a strict subset, never a mismatch.
    public function progressTowns(Request $request, $id){
        $district = $request->query('district');
        if (!$district) {
            return response()->json(['error' => 'Missing district'], 400);
        }

        $permittedMemberIds = InternalElectionPermission::where('election_id', $id)
            ->pluck('member_id')->filter()->unique()->values();

        $votedMemberIds = InternalElectionVote::with('user')
            ->where('internal_election_id', $id)
            ->get()
            ->pluck('user.member_id')
            ->filter()
            ->map(fn($id) => ltrim((string) $id, '0'))
            ->unique();
        $votedSet = $votedMemberIds->flip();

        // ?base=app: the "registered and logged in to the app" table's drilldown
        // - restrict to permitted voters who are registered in the app.
        if ($request->query('base') === 'app') {
            $registeredSet = $this->registeredMemberSet($votedMemberIds);
            $permittedMemberIds = $permittedMemberIds
                ->filter(fn($memberId) => $this->isAppRegistered($memberId, $registeredSet))
                ->values();
        }

        $fpmRows = \DB::table('fpm_users')
            ->whereIn('MemberId', $permittedMemberIds)
            ->get(['MemberId', 'district', 'town'])
            ->keyBy('MemberId');

        $districtMemberIds = $permittedMemberIds->filter(function ($memberId) use ($fpmRows, $district) {
            $row = $fpmRows->get($memberId);
            $voterDistrict = ($row && $row->district) ? $row->district : 'بدون دائرة';
            return $voterDistrict === $district;
        });

        $townStats = [];
        foreach ($districtMemberIds as $memberId) {
            $row = $fpmRows->get($memberId);
            $town = ($row && $row->town) ? $row->town : 'بدون بلدة';
            if (!isset($townStats[$town])) {
                $townStats[$town] = ['permitted' => 0, 'voted' => 0];
            }
            $townStats[$town]['permitted']++;
            if ($votedSet->has(ltrim((string) $memberId, '0'))) {
                $townStats[$town]['voted']++;
            }
        }

        $townRows = collect($townStats)->map(function ($stats, $town) {
            return [
                'town' => $town,
                'permitted' => $stats['permitted'],
                'voted' => $stats['voted'],
                'remaining' => $stats['permitted'] - $stats['voted'],
                'turnout' => $stats['permitted'] > 0 ? round($stats['voted'] / $stats['permitted'] * 100, 1) : 0,
            ];
        })->sortByDesc('turnout')->values();

        return response()->json(['district' => $district, 'towns' => $townRows]);
    }

    public function exportProgressByDistrict($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        return Excel::download(new InternalElectionProgressByDistrictExport($election->id), 'progress-by-district-' . $election->id . '.xlsx');
    }

    public function exportProgressByTown($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        return Excel::download(new InternalElectionProgressByTownExport($election->id), 'progress-by-town-' . $election->id . '.xlsx');
    }

    public function districtVotingSettings($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        $stateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');

        $states = ElectionState::whereIn('id', $stateIds)->orderBy('name')->get();

        $settingsByStateId = InternalElectionDistrictVotingSetting::where('election_id', $election->id)
            ->pluck('voting_enabled', 'election_state_id');

        // Candidate count per district, shown alongside the toggle so the
        // admin can see at a glance why a district might not need a real
        // vote (1-3 uncontested candidates, or an agreed رديف among 4).
        $candidateCounts = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->whereIn('internal_election_candidate_states.election_state_id', $stateIds)
            ->select('internal_election_candidate_states.election_state_id', \DB::raw('COUNT(*) as candidate_count'))
            ->groupBy('internal_election_candidate_states.election_state_id')
            ->pluck('candidate_count', 'election_state_id');

        return view('internal-election.district-voting-settings', [
            'election' => $election,
            'states' => $states,
            'settingsByStateId' => $settingsByStateId,
            'candidateCounts' => $candidateCounts,
        ])->with('pageTitle', 'District Voting Settings - ' . $election->title);
    }

    public function updateDistrictVotingSettings(Request $request, $id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        // Checkbox convention: only checked (enabled) districts are
        // submitted, so any district id not present here is being turned
        // off. Both branches write an explicit row - absence of a row
        // defaulting to "on" only applies to districts that have never
        // been touched by this form at all.
        $enabledStateIds = array_map('intval', (array) $request->input('enabled_states', []));

        $allStateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');

        foreach ($allStateIds as $stateId) {
            InternalElectionDistrictVotingSetting::updateOrCreate(
                ['election_id' => $election->id, 'election_state_id' => $stateId],
                ['voting_enabled' => in_array($stateId, $enabledStateIds)]
            );
        }

        return redirect(route('admin.internal-election.district-voting-settings', $election->id))
            ->with('message', 'District voting settings updated');
    }

    // Candidate Activity: like Results, but never shows a vote count, a
    // rank, a total or a time - only whether each candidate has received any
    // vote yet. Safe to show to someone who must not learn the results.
    // Candidates are always listed in the fixed admin display order (then
    // family name), never sorted by votes, and only a boolean per candidate
    // is ever passed to the view, never a number.
    public function candidateActivity($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors('Election not found');
        }

        $stateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');

        $allStates = ElectionState::whereIn('id', $stateIds)->orderBy('name')->get();

        $votingDisabledStateIds = InternalElectionDistrictVotingSetting::where('election_id', $election->id)
            ->where('voting_enabled', false)
            ->pluck('election_state_id')
            ->flip();

        // Which candidates have at least one vote - ids only, no counts.
        $votedCandidateIds = InternalElectionVote::where('internal_election_id', $election->id)
            ->distinct()
            ->pluck('candidate_id')
            ->flip();

        $sections = $allStates->map(function ($state) use ($election, $votingDisabledStateIds, $votedCandidateIds) {
            $candidates = $election->candidates()
                ->whereHas('electionStates', function ($q) use ($state) {
                    $q->where('election_states.id', $state->id);
                })
                ->get()
                ->sort(function ($a, $b) {
                    $aOrder = $a->display_order !== null ? $a->display_order : PHP_INT_MAX;
                    $bOrder = $b->display_order !== null ? $b->display_order : PHP_INT_MAX;
                    if ($aOrder !== $bOrder) {
                        return $aOrder <=> $bOrder;
                    }
                    return strcmp($a->family_name ?? '', $b->family_name ?? '');
                })->values();

            return [
                'district' => $state->name,
                'voting_disabled' => $votingDisabledStateIds->has($state->id),
                'candidates' => $candidates->map(fn($c) => [
                    'name' => $c->name,
                    'has_votes' => $votedCandidateIds->has($c->id),
                ])->all(),
            ];
        })->values();

        return view('internal-election.candidate-activity', compact('election', 'sections'))
            ->with('pageTitle', 'Candidate Activity - ' . $election->title);
    }

    public function export($id){
        $election = InternalElection::find($id);
        if(!$election){
            return redirect(route('admin.internal-election.index'))->withErrors( 'No election was found');
        }

        // Only the states this election actually has candidates in — a
        // universal ElectionState::all() would render an empty section for
        // every one of the ~30 states nationwide instead of just the
        // handful this election is actually contested in.
        $stateIds = \DB::table('internal_election_candidate_states')
            ->join('internal_election_candidates', 'internal_election_candidates.id', '=', 'internal_election_candidate_states.candidate_id')
            ->where('internal_election_candidates.election_id', $election->id)
            ->distinct()
            ->pluck('internal_election_candidate_states.election_state_id');

        $allStates = ElectionState::whereIn('id', $stateIds)->orderBy('name')->get();

        // Districts to actually display — everything by default, or just
        // the ones the admin checked in the filter box. Anything selected
        // that this election doesn't actually have candidates in is
        // ignored (intersect), so a stale/tampered query string can't
        // produce a bogus section.
        $selectedStateIds = request()->filled('states')
            ? array_map('intval', (array) request('states'))
            : $allStates->pluck('id')->all();

        $states = $allStates->whereIn('id', $selectedStateIds)->values();

        // Per-district voting toggle - absence of a row means voting is on
        // (the default). Off districts are already-agreed/uncontested, so
        // the report ranks by the admin's own display_order instead of
        // vote count, and the winner/رديف badges apply regardless of
        // whether any votes were actually cast (there usually won't be any).
        $votingDisabledStateIds = InternalElectionDistrictVotingSetting::where('election_id', $election->id)
            ->where('voting_enabled', false)
            ->pluck('election_state_id')
            ->flip();

        // Every candidate per state, including those with zero votes, so
        // the report is a complete tally rather than only listing whoever
        // received at least one vote.
        $results = $states->map(function($state) use ($election, $votingDisabledStateIds){
            $votingDisabled = $votingDisabledStateIds->has($state->id);

            $candidates = $election->candidates()
                ->whereHas('electionStates', function($q) use ($state){
                    $q->where('election_states.id', $state->id);
                })
                ->withCount(['internalElectionVotes as votes_count'])
                ->get();

            // Tie-break rule: on equal votes, the older candidate ranks
            // higher. Only candidates linked to a real FPM member have a
            // birthdate on file - manually-entered candidates (no
            // member_id) fall back to stable relative order instead.
            $birthDates = \DB::table('fpm_users')
                ->whereIn('MemberId', $candidates->pluck('member_id')->filter())
                ->pluck('BirthDate', 'MemberId');

            if ($votingDisabled) {
                // Already-agreed district - rank by the admin's manually
                // set display_order (candidates without one sort last,
                // alphabetically by family name among themselves), not by
                // vote count (there typically are none).
                $candidates = $candidates->sort(function($a, $b) {
                    $aOrder = $a->display_order !== null ? $a->display_order : PHP_INT_MAX;
                    $bOrder = $b->display_order !== null ? $b->display_order : PHP_INT_MAX;
                    if ($aOrder !== $bOrder) {
                        return $aOrder <=> $bOrder;
                    }
                    return strcmp($a->family_name ?? '', $b->family_name ?? '');
                })->values();
            } else {
                $candidates = $candidates->sort(function($a, $b) use ($birthDates) {
                    if ($a->votes_count !== $b->votes_count) {
                        return $b->votes_count <=> $a->votes_count;
                    }
                    $aBirth = $birthDates->get($a->member_id);
                    $bBirth = $birthDates->get($b->member_id);
                    return ($aBirth && $bBirth) ? $aBirth <=> $bBirth : 0;
                })->values();
            }

            // Exposed on each candidate so the report can show it on demand
            // (e.g. to explain a tie-break outcome) without a separate lookup.
            $candidates->each(function($c) use ($birthDates) {
                $c->birth_date = $birthDates->get($c->member_id);
            });

            return [
                'state_label' => $state->name,
                'candidates' => $candidates,
                'voters' => $candidates->sum('votes_count'),
                'voting_disabled' => $votingDisabled,
            ];
        });

        // Districts sharing the exact same candidate set are really one
        // shared race (e.g. a seat split across two districts, like بعلبك
        // والهرمل) - merge them into a single section with a combined
        // heading instead of repeating the identical candidate list once
        // per district.
        $merged = collect();
        foreach ($results as $row) {
            $key = $row['candidates']->pluck('id')->sort()->values()->implode(',');

            $existingIndex = $key !== '' ? $merged->search(function($existing) use ($key) {
                return ($existing['_merge_key'] ?? null) === $key;
            }) : false;

            if ($existingIndex !== false) {
                $existing = $merged[$existingIndex];
                $existing['state_label'] .= '، ' . $row['state_label'];
                $merged[$existingIndex] = $existing;
            } else {
                $row['_merge_key'] = $key;
                $merged->push($row);
            }
        }
        $results = $merged->map(function($row){
            unset($row['_merge_key']);
            return $row;
        })->values();

        return view('election.report')->with(compact('election','results','allStates','selectedStateIds'));
    }
}
