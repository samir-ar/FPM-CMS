<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectApplications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Personal-info forms in the app (Round 4 part 1, read side, 2026-12-13): list, form layout, member lookup, one form, its pictures and PDF.
// Same rules as the other FPM Connect areas: the member id comes from the signed-in account, our table says whether the door is open,
// FPM Connect checks the real role and the record again. Personal data is never stored or logged here.
class ConnectApplicationsController extends ConnectController
{
    public function index(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), ['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:5000', 'per_page' => 'nullable|integer|min:1|max:50']);

        return $this->guarded($request, $v, fn($m) => response()->json($apps->list($m, array_filter($request->only(['q', 'page', 'per_page']), fn($x) => $x !== null && $x !== ''))), 'view', 'applications');
    }

    public function formOptions(Request $request, ConnectApplications $apps)
    {
        return $this->guarded($request, Validator::make([], []), fn($m) => response()->json($apps->formOptions($m)), 'view', 'applications');
    }

    public function lookup(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), ['member_id' => ['required', 'string', 'regex:/^[A-Za-z0-9+-]{1,32}$/']]);

        return $this->guarded($request, $v, function ($m) use ($request, $apps) {
            $d = $apps->lookup($m, (string) $request->input('member_id'));

            return $d === null ? response()->json(['error' => 'member_not_found'], 404) : response()->json($d);
        }, 'create', 'applications');
    }

    public function detail(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $apps) {
            $d = $apps->detail($m, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'applications');
    }

    // a picture or the PDF, streamed through the same checks (never a public link, never cached)
    public function file(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'kind' => 'required|in:' . implode(',', array_merge(ConnectApplications::FILE_KINDS, ['pdf']))]);

        return $this->guarded($request, $v, function ($m) use ($request, $apps) {
            $kind = (string) $request->input('kind');
            $res = $apps->download($m, (int) $request->input('id'), $kind === 'pdf' ? null : $kind);

            return $res === null ? response()->json(['error' => 'not_found'], 404) : $this->streamFile($res);
        }, 'view', 'applications');
    }

    // ---- writes (Round 4 part 2, 2026-12-13) ----
    const KEY = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    private static function bodyRules(): array
    {
        return [
            'idempotency_key' => self::KEY,
            'application_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 day',
            'position_applied' => 'required|string|max:255',
            'concerned' => ['required', 'string', 'regex:/^[dl]-\d{1,9}$/'],
            'fields' => 'present|array|max:80',
            'fields.*' => 'nullable|string|max:5000',
            'rows' => 'present|array|max:20',
            'rows.*' => 'nullable|array|max:50',
            'rows.*.*' => 'array',
            'languages' => 'present|array|max:60',
            'languages.*' => 'string|max:50',
            'interests' => 'present|array|max:60',
            'interests.*' => 'string|max:50',
        ];
    }

    private function tooBig(Request $request)
    {
        $size = strlen(json_encode(array_intersect_key($request->all(), array_flip(ConnectApplications::BODY_KEYS)), JSON_UNESCAPED_UNICODE));

        return $size > 256 * 1024 ? response()->json(['error' => 'payload_too_large', 'fields' => []], 413) : null;
    }

    public function create(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), self::bodyRules() + ['member_id' => ['required', 'string', 'regex:/^[A-Za-z0-9+-]{1,32}$/']]);

        return $this->guarded($request, $v, function ($m) use ($request, $apps) {
            return $this->tooBig($request) ?? response()->json($apps->create($m, strtolower($request->input('idempotency_key')), $request->only(array_merge(['member_id'], ConnectApplications::BODY_KEYS))), 201);
        }, 'create', 'applications');
    }

    // FPM Connect decides whether this member may edit THIS form (edit_main); a follower without it gets 403 there
    public function edit(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), self::bodyRules() + ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $apps) {
            return $this->tooBig($request) ?? response()->json($apps->update($m, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $request->only(ConnectApplications::BODY_KEYS)), 201);
        }, 'view', 'applications');
    }

    public function uploadFile(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make(['id' => $request->input('id'), 'kind' => $request->input('kind'), 'idempotency_key' => $request->input('idempotency_key'), 'file' => $request->file('file')], [
            'id' => 'required|integer|min:1', 'kind' => 'required|in:' . implode(',', ConnectApplications::UPLOAD_KINDS), 'idempotency_key' => self::KEY,
            'file' => 'required|file|max:5120',
        ]);

        $kind = (string) $request->input('kind');
        $need = $kind === 'hr-signature' ? 'review_hr' : ($kind === 'jc-signature' ? 'review_jc' : 'view');

        return $this->guarded($request, $v, function ($m) use ($request, $apps) {
            $file = $request->file('file');
            $ext = strtolower(pathinfo($this->sentName($request, $file), PATHINFO_EXTENSION));

            return response()->json($apps->uploadFile($m, (int) $request->input('id'), (string) $request->input('kind'), strtolower($request->input('idempotency_key')),
                $file->getRealPath(), 'file.' . (preg_match('/^[a-z0-9]{1,5}$/', $ext) ? $ext : 'bin')), 201);
        }, $need, 'applications');
    }

    public function clearSignature(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'idempotency_key' => self::KEY, 'kind' => 'nullable|in:signature,hr-signature,jc-signature']);
        $kind = (string) ($request->input('kind') ?: 'signature');
        $need = $kind === 'hr-signature' ? 'review_hr' : ($kind === 'jc-signature' ? 'review_jc' : 'view');

        return $this->guarded($request, $v, fn($m) => response()->json($apps->clearSignature($m, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $kind), 201), $need, 'applications');
    }

    // the reviewers' opinion (HR / judicial committee): only accounts with that review right; FPM Connect checks it again
    public function review(Request $request, ConnectApplications $apps)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1', 'which' => 'required|in:hr,jc', 'idempotency_key' => self::KEY,
            'received_at' => 'present|nullable|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 day',
            'opinion_date' => 'present|nullable|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 day',
            'decision' => 'present|nullable|string|max:50', 'notes' => 'present|nullable|string|max:5000', 'officer_name' => 'present|nullable|string|max:255',
        ]);
        $need = $request->input('which') === 'jc' ? 'review_jc' : 'review_hr';

        return $this->guarded($request, $v, fn($m) => response()->json($apps->review($m, (int) $request->input('id'), (string) $request->input('which'),
            strtolower($request->input('idempotency_key')), $request->only(ConnectApplications::REVIEW_KEYS)), 201), $need, 'applications');
    }
}
