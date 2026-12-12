<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectReferrals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Referrals in the app: view, comment, transfer, status, create/edit/files (2026-12-07). Same rules as Meeting Minutes (ConnectController): the member id comes
// from the signed-in account, our table decides who may ask, FPM Connect checks the real permission again every time.
class ConnectReferralsController extends ConnectController
{
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    // scope 'my' = referrals that concern this member (FPM Connect asks only a login); 'all' = the full list ("show" permission)
    public function index(Request $request, ConnectReferrals $referrals)
    {
        $scope = $request->input('scope') === 'all' ? 'all' : 'my';
        $v = Validator::make($request->all(), [
            'scope' => 'nullable|in:all,my',
            'page' => 'nullable|integer|min:1|max:100000',
            'per_page' => 'nullable|integer|min:1|max:50',
            'referral_number' => 'nullable|string|max:50',
            'subject' => 'nullable|string|max:100',
            'referral_type_id' => 'nullable|integer|min:1',
            'department' => 'nullable|string|max:100',
            'display_status' => 'nullable|in:all,pending_coordinator,rejected,waiting_secretariat,returned_for_review,waiting_event_manager,completed',
            'org_view' => ['nullable', 'regex:/^[a-z_]{1,20}$/'],
            'org_scope' => ['nullable', 'regex:/^(department|local):[0-9]{1,9}$/'],
            'local_department_id' => 'nullable|integer|min:1',
            'year' => 'nullable|integer|min:2000|max:2100',
            'month' => 'nullable|integer|min:1|max:12',
        ]);
        $keys = ['page', 'per_page', 'referral_number', 'subject', 'referral_type_id', 'department', 'display_status'];
        if ($scope === 'all') {   // FPM Connect refuses unknown parameters, so these never go with "my"
            $keys = array_merge($keys, ['org_view', 'org_scope', 'local_department_id', 'year', 'month']);
        }

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals, $scope, $keys) {
            $q = array_filter($request->only($keys), fn($x) => $x !== null && $x !== '');

            return response()->json($referrals->list($memberId, $scope, $q));
        }, $scope === 'all' ? 'list' : 'view', 'referrals');
    }

    public function detail(Request $request, ConnectReferrals $referrals)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals) {
            $d = $referrals->detail($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'detail', 'referrals');
    }

    // Comment (optionally naming people), and comment + transfer. FPM Connect decides whether this member may, on this
    // referral, and which people may be named; it also sends the e-mails.
    public function comment(Request $request, ConnectReferrals $referrals)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'body' => 'required|string|max:5000',
            'tagged_user_ids' => 'nullable|array|max:50',
            'tagged_user_ids.*' => 'integer|min:1|distinct',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals) {
            $data = ['body' => $request->input('body')];
            $tagged = array_map('intval', array_values((array) $request->input('tagged_user_ids', [])));
            if ($tagged) {
                $data['tagged_user_ids'] = $tagged;
            }

            return response()->json($referrals->act($memberId, (int) $request->input('id'), 'comment', strtolower($request->input('idempotency_key')), $data), 201);
        }, 'detail', 'referrals');
    }

    public function transfer(Request $request, ConnectReferrals $referrals)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'comment' => 'required|string|max:5000',
            'transfer_to' => 'required|integer|min:1',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals) {
            $data = ['comment' => $request->input('comment'), 'transfer_to' => (int) $request->input('transfer_to')];

            return response()->json($referrals->act($memberId, (int) $request->input('id'), 'transfer', strtolower($request->input('idempotency_key')), $data), 201);
        }, 'detail', 'referrals');
    }

    const STATUS_ACTIONS = 'workflow_approve,workflow_decline,secretariat_approve,secretariat_decline,event_manager_approve,event_manager_decline,complete,hold,cancel';

    // Approve, decline, complete, hold, cancel. FPM Connect refuses any action it did not offer on this referral.
    public function status(Request $request, ConnectReferrals $referrals)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'action' => 'required|in:' . self::STATUS_ACTIONS,
            'reason' => 'required_if:action,workflow_decline|nullable|string|max:1000',
            'push_to_calendar' => 'nullable|boolean',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals) {
            // FPM Connect refuses a field that does not belong to the action, so only what applies is sent
            $data = ['action' => $request->input('action')];
            if ($data['action'] === 'workflow_decline') {
                $data['reason'] = $request->input('reason');
            }
            if ($request->input('push_to_calendar') !== null) {
                $data['push_to_calendar'] = $request->boolean('push_to_calendar');
            }

            return response()->json($referrals->act($memberId, (int) $request->input('id'), 'status', strtolower($request->input('idempotency_key')), $data), 201);
        }, 'detail', 'referrals');
    }

    // ---- create, edit, add a file. Our table must say "create"; FPM Connect checks every rule again. ----

    const FILE_RULE = 'file|max:20480|mimes:pdf,doc,docx,jpg,jpeg,png';

    const FIELDS = ['referral_type_id', 'subject', 'reference', 'local_department_id', 'transfer_to', 'needs_funding', 'political_event',
        'needs_president_attendance', 'needs_logistics', 'logistics_details', 'event_location', 'contact_phone', 'event_datetime'];

    public function formOptions(Request $request, ConnectReferrals $referrals)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json($referrals->formOptions($memberId)), 'create', 'referrals');
    }

    // multipart/form-data: "data" (JSON string), "idempotency_key", "file" (optional, one)
    public function create(Request $request, ConnectReferrals $referrals)
    {
        return $this->saveReferral($request, $referrals, 'create');
    }

    // same shape plus "id": the whole referral is replaced (type and recipient cannot change)
    public function edit(Request $request, ConnectReferrals $referrals)
    {
        return $this->saveReferral($request, $referrals, 'edit');
    }

    public function attach(Request $request, ConnectReferrals $referrals)
    {
        $rules = [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'file' => 'nullable|required_without:files|' . self::FILE_RULE,
            'files' => 'nullable|required_without:file|array|min:1|max:5',
            'files.*' => self::FILE_RULE,
        ];
        $v = Validator::make($request->all() + ['file' => $request->file('file'), 'files' => $request->file('files')], $rules);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals) {
            if ($tooBig = $this->filesTooLarge($request)) {
                return $tooBig;
            }
            [$path, $name] = $this->uploads($request);

            return response()->json($referrals->save($memberId, 'attachments', (int) $request->input('id'), strtolower($request->input('idempotency_key')), [], $path, $name), 201);
        }, 'create', 'referrals');
    }

    // up to 40 MB together (FPM Connect checks again); one file keeps the old single-file path
    private function filesTooLarge(Request $request)
    {
        $total = 0;
        foreach ((array) $request->file('files') as $f) {
            $total += $f->getSize();
        }

        return $total > 40 * 1024 * 1024 ? response()->json(['error' => 'files_too_large', 'fields' => []], 413) : null;
    }

    // [path or list, name]: one file as before, or a list of ['path','name'] for files[] (names are the signed ones)
    private function uploads(Request $request): array
    {
        $many = $request->file('files');
        if (is_array($many)) {
            $names = (array) $request->input('file_list', []);
            $list = [];
            foreach (array_values($many) as $i => $f) {
                $list[] = ['path' => $f->getRealPath(), 'name' => $this->cleanFileName($f, (string) ($names[$i]['name'] ?? $f->getClientOriginalName()))];
            }

            return [$list, null];
        }
        $file = $request->file('file');

        return $file ? [$file->getRealPath(), $this->cleanFileName($file, $this->sentName($request, $file))] : [null, null];
    }

    private function saveReferral(Request $request, ConnectReferrals $referrals, string $what)
    {
        $data = json_decode((string) $request->input('data'), true);
        // only the fields FPM Connect knows; empty ones are left out (it refuses fields that do not apply)
        $data = array_filter(array_intersect_key(is_array($data) ? $data : [], array_flip(self::FIELDS)), fn($x) => $x !== null && $x !== '');
        if ($what === 'edit') {
            unset($data['referral_type_id'], $data['transfer_to']);
        }
        $v = Validator::make($data + ['id' => $request->input('id'), 'idempotency_key' => $request->input('idempotency_key'), 'file' => $request->file('file'), 'files' => $request->file('files')], [
            'id' => $what === 'edit' ? 'required|integer|min:1' : 'nullable',
            'idempotency_key' => self::UUID_V4,
            'referral_type_id' => $what === 'create' ? 'required|integer|min:1' : 'nullable',
            'subject' => 'required|string|max:5000',
            'reference' => 'nullable|string|max:255',
            'local_department_id' => 'nullable|integer|min:1',
            'transfer_to' => 'nullable|integer|min:1',
            'needs_funding' => 'nullable|boolean',
            'political_event' => 'nullable|boolean',
            'needs_president_attendance' => 'nullable|boolean',
            'needs_logistics' => 'nullable|boolean',
            'logistics_details' => 'nullable|string|max:5000',
            'event_location' => 'nullable|string|max:255',
            'contact_phone' => ['nullable', 'regex:/^[0-9+ ]{6,15}$/'],
            'event_datetime' => 'nullable|date_format:Y-m-d H:i',
            'file' => $what === 'create' ? 'nullable|prohibits:files|' . self::FILE_RULE : 'prohibited',
            'files' => $what === 'create' ? 'nullable|array|min:1|max:5' : 'prohibited',
            'files.*' => self::FILE_RULE,
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals, $what, $data) {
            foreach (['referral_type_id', 'local_department_id', 'transfer_to'] as $k) {
                if (isset($data[$k])) {
                    $data[$k] = (int) $data[$k];
                }
            }
            foreach (['needs_funding', 'political_event', 'needs_president_attendance', 'needs_logistics'] as $k) {
                if (isset($data[$k])) {
                    $data[$k] = filter_var($data[$k], FILTER_VALIDATE_BOOLEAN);
                }
            }
            if ($tooBig = $this->filesTooLarge($request)) {
                return $tooBig;
            }
            [$path, $name] = $this->uploads($request);

            return response()->json($referrals->save($memberId, $what, $what === 'edit' ? (int) $request->input('id') : null,
                strtolower($request->input('idempotency_key')), $data, $path, $name), 201);
        }, 'create', 'referrals');
    }

    // the name the website will show: no folders or control characters, the real ending kept
    private function cleanFileName($file, string $sent): string
    {
        $name = preg_replace('#[\x00-\x1F\\\\/:*?"<>|]+#u', '', $sent);
        $name = ltrim(trim((string) $name), '.');

        return $name === '' ? 'file.' . strtolower($file->getClientOriginalExtension()) : mb_substr($name, -120);
    }

    // E-mail the referral's PDF. FPM Connect writes, attaches and sends it; we only check the shape of what was typed.
    public function email(Request $request, ConnectReferrals $referrals)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
            'to' => 'required|array|min:1|max:10',
            'to.*' => 'required|string|max:254|email:rfc',
            'cc' => 'nullable|array|max:9',
            'cc.*' => 'required|string|max:254|email:rfc',
        ]);
        // To and CC together: at most 10, and nobody twice
        $v->after(function ($v) use ($request) {
            $all = array_merge((array) $request->input('to', []), (array) $request->input('cc', []));
            $lower = array_map(fn($a) => is_string($a) ? mb_strtolower($a) : '', $all);
            if (count($all) > 10 || count(array_unique($lower)) !== count($all)) {
                $v->errors()->add('to', 'too many or repeated addresses');
            }
        });

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals) {
            $data = [
                'subject' => preg_replace('/\s+/u', ' ', $request->input('subject')),
                'to' => array_values($request->input('to')),
                'body' => $request->input('body'),
            ];
            if ($cc = array_values((array) $request->input('cc', []))) {
                $data['cc'] = $cc;
            }

            return response()->json($referrals->act($memberId, (int) $request->input('id'), 'email', strtolower($request->input('idempotency_key')), $data), 201);
        }, 'print', 'referrals');
    }

    // an attachment or the PDF, streamed through the same checks (never a public link)
    public function file(Request $request, ConnectReferrals $referrals)
    {
        $pdf = $request->input('kind') === 'pdf';
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'kind' => 'required|in:attachment,pdf',
            'attachment_id' => 'required_if:kind,attachment|nullable|integer|min:1',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $referrals, $pdf) {
            $res = $referrals->download($memberId, (int) $request->input('id'), $pdf ? null : (int) $request->input('attachment_id'));

            return $res === null ? response()->json(['error' => 'not_found'], 404) : $this->streamFile($res);
        }, $pdf ? 'print' : 'view', 'referrals');
    }
}
