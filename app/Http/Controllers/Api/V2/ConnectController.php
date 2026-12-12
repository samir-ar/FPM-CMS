<?php

namespace App\Http\Controllers\Api\V2;

use App\ConnectStaffAccess;
use App\Support\ConnectMinutes;
use App\Support\ConnectNoAccess;
use App\Support\ConnectRefused;
use App\Support\MemberId;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

// FPM Connect in the app (Referrals + Meeting Minutes, 2026-12-07). What this member may SEE. The member id is the one of
// the signed-in account (set by the sign-in check), never a value the app sends. The real permission is checked again by
// FPM Connect whenever the member opens or saves something.
class ConnectController extends Controller
{
    public function access(Request $request)
    {
        $member = $request->user ?? null;   // set by the 'fpm-auth' sign-in check; null for a guest

        return response()->json(ConnectStaffAccess::visibleFor($member?->member_id));
    }

    // ---- Meeting Minutes (view only), passed through from FPM Connect; nothing is stored here ----

    public function minutesFilters(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), ['org_view' => ['nullable', 'regex:/^[a-z_]{1,20}$/']]);

        return $this->guarded($request, $v, fn($memberId) => response()->json($minutes->filters($memberId, $request->input('org_view'))));
    }

    public function minutes(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), [
            'page' => 'nullable|integer|min:1|max:100000',
            'per_page' => 'nullable|integer|min:1|max:50',
            'org_view' => ['nullable', 'regex:/^[a-z_]{1,20}$/'],
            'org_scope' => ['nullable', 'regex:/^(department|local):[0-9]{1,9}$/'],
            'department_id' => 'nullable|integer|min:1',
            'local_department_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes) {
            $q = array_filter([
                'page' => $request->input('page'), 'per_page' => $request->input('per_page'),
                'org_view' => $request->input('org_view'), 'org_scope' => $request->input('org_scope'),
                'department_id' => $request->input('department_id'), 'local_department_id' => $request->input('local_department_id'),
                'title' => $request->input('search'), 'location' => $request->input('location'), 'start_date' => $request->input('start_date'), 'end_date' => $request->input('end_date'),
            ], fn($x) => $x !== null && $x !== '');

            return response()->json($minutes->list($memberId, $q));
        });
    }

    public function minutesDetail(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes) {
            $d = $minutes->detail($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        });
    }

    // the signed file or the PDF, streamed through the same checks (never a public link)
    public function minutesFile(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'kind' => 'required|in:file,pdf']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes) {
            $res = $minutes->download($memberId, (int) $request->input('id'), $request->input('kind'));
            if ($res === null) {
                return response()->json(['error' => 'not_found'], 404);
            }

            return $this->streamFile($res);
        });
    }

    // a file handed on from FPM Connect: always a download, never cached, never guessed at by the phone
    protected function streamFile($res)
    {
        $type = $res->getHeaderLine('Content-Type') ?: 'application/octet-stream';
        $body = $res->getBody();

        return response()->stream(function () use ($body) {
            while (!$body->eof()) {
                echo $body->read(8192);
            }
        }, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => preg_match('/^attachment/i', $res->getHeaderLine('Content-Disposition')) ? $res->getHeaderLine('Content-Disposition') : 'attachment',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    // ---- Create Meeting Minutes (2026-12-07). Our table must say "create"; FPM Connect checks everything again. ----

    public function minutesFormOptions(Request $request, ConnectMinutes $minutes)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json($minutes->formOptions($memberId)), 'create');
    }

    // ---- change a meeting: edit form, update, delete, signed copy, monthly counts (2026-12-12) ----

    public function minutesEditForm(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes) {
            $d = $minutes->editForm($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'edit');
    }

    public function minutesStats(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), ['month' => 'required|integer|min:1|max:12', 'year' => 'required|integer|min:2000|max:2100']);

        return $this->guarded($request, $v, fn($memberId) => response()->json($minutes->stats($memberId, (int) $request->input('month'), (int) $request->input('year'))), 'stats');
    }

    private const KEY_RULE = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    public function minutesUpdate(Request $request, ConnectMinutes $minutes)
    {
        $data = json_decode((string) $request->input('data'), true);
        $data = is_array($data) ? $data : [];
        $v = Validator::make($data + ['idempotency_key' => $request->input('idempotency_key'), 'id' => $request->input('id')], [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::KEY_RULE,
            'title' => 'required|string|max:255',
            'location' => 'required|string|max:255',
            'meeting_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 year',
            'agenda' => 'nullable|string|max:10000',
            'content' => 'nullable|string|max:10000',
            'guests' => 'nullable|string|max:2000',
            'present' => 'required|array|min:1|max:500',
            'present.*' => 'integer|min:1|distinct',
            'excused' => 'nullable|array|max:500',
            'excused.*.id' => 'required|integer|min:1|distinct',
            'excused.*.excuse' => 'nullable|string|max:1000',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes, $data) {
            // agenda / content only when sent: a missing one keeps the stored (maybe formatted) text
            $clean = [
                'title' => $data['title'], 'location' => $data['location'], 'meeting_date' => $data['meeting_date'], 'guests' => (string) ($data['guests'] ?? ''),
                'present' => array_map('intval', array_values($data['present'])),
                'excused' => array_map(fn($e) => ['id' => (int) $e['id'], 'excuse' => (string) ($e['excuse'] ?? '')], array_values($data['excused'] ?? [])),
            ];
            foreach (['agenda', 'content'] as $k) {
                if (array_key_exists($k, $data) && $data[$k] !== null) {
                    $clean[$k] = $data[$k];
                }
            }

            return response()->json($minutes->update($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $clean), 201);
        }, 'edit');
    }

    public function minutesDelete(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'idempotency_key' => self::KEY_RULE]);

        return $this->guarded($request, $v, fn($memberId) => response()->json($minutes->delete($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')))), 'delete');
    }

    public function minutesSigned(Request $request, ConnectMinutes $minutes)
    {
        $v = Validator::make(['id' => $request->input('id'), 'idempotency_key' => $request->input('idempotency_key'), 'file' => $request->file('file')], [
            'id' => 'required|integer|min:1', 'idempotency_key' => self::KEY_RULE, 'file' => 'required|file|max:2048|mimes:pdf,jpg,jpeg,png',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes) {
            $file = $request->file('file');

            return response()->json($minutes->uploadSigned($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')),
                $file->getRealPath(), 'file.' . strtolower(pathinfo($this->sentName($request, $file), PATHINFO_EXTENSION))), 201);
        }, 'edit');
    }

    // multipart/form-data: "data" (JSON string), "idempotency_key" (one per form submission, same on every retry), "file" (optional)
    public function minutesCreate(Request $request, ConnectMinutes $minutes)
    {
        $data = json_decode((string) $request->input('data'), true);
        $data = is_array($data) ? $data : [];
        $v = Validator::make($data + ['idempotency_key' => $request->input('idempotency_key'), 'file' => $request->file('file')], [
            'idempotency_key' => ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'],
            'local_department_id' => 'nullable|integer|min:1',
            'title' => 'required|string|max:255',
            'location' => 'required|string|max:255',
            'meeting_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 year',
            'agenda' => 'required|string|max:10000',
            'content' => 'required|string|max:10000',
            'guests' => 'nullable|string|max:2000',
            'present' => 'required|array|min:1|max:500',
            'present.*' => 'integer|min:1|distinct',
            'excused' => 'nullable|array|max:500',
            'excused.*.id' => 'required|integer|min:1|distinct',
            'excused.*.excuse' => 'nullable|string|max:1000',
            'file' => 'nullable|file|max:20480|mimes:pdf,doc,docx,jpg,jpeg,png',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes, $data) {
            // only the fields FPM Connect knows, in the shape it expects
            $clean = [
                'local_department_id' => isset($data['local_department_id']) ? (int) $data['local_department_id'] : null,
                'title' => $data['title'], 'location' => $data['location'], 'meeting_date' => $data['meeting_date'],
                'agenda' => $data['agenda'], 'content' => $data['content'], 'guests' => (string) ($data['guests'] ?? ''),
                'present' => array_map('intval', array_values($data['present'])),
                'excused' => array_map(fn($e) => ['id' => (int) $e['id'], 'excuse' => (string) ($e['excuse'] ?? '')], array_values($data['excused'] ?? [])),
            ];
            $file = $request->file('file');

            return response()->json($minutes->create($memberId, strtolower($request->input('idempotency_key')), $clean,
                $file?->getRealPath(), $file ? 'file.' . strtolower(pathinfo($this->sentName($request, $file), PATHINFO_EXTENSION)) : null), 201);
        }, 'create');
    }

    // the name the app signed ('sealed' middleware); the upload's own name is only the fallback
    protected function sentName(Request $request, $file): string
    {
        return (string) ($request->input('file_name') ?? $file->getClientOriginalName());
    }

    // Fail closed: a guest, a member without Meeting Minutes access in our table, bad input, a refused pass, or any FPM Connect
    // trouble ends as a plain refusal / "unavailable" with no detail.
    protected function guarded(Request $request, $validator, callable $go, string $need = 'view', string $area = 'minutes')
    {
        $member = $request->user ?? null;
        $memberId = $member ? MemberId::normalize($member->member_id) : '';
        $may = $memberId === '' ? [] : ConnectStaffAccess::visibleFor($memberId)[$area];
        if (empty($may['view']) || empty($may[$need])) {
            return response()->json(['error' => 'no_access'], 403);
        }
        if ($validator->fails()) {
            return response()->json(['error' => 'invalid_input', 'fields' => $validator->errors()->keys()], 422);
        }
        try {
            return $go($memberId);
        } catch (ConnectNoAccess $e) {
            return response()->json(['error' => 'no_access'], 403);
        } catch (ConnectRefused $e) {
            return response()->json(['error' => $e->error, 'fields' => $e->fields] + ($e->note === null ? [] : ['message' => $e->note]) + $e->extra, $e->status);
        } catch (\Throwable $e) {
            Log::warning('FPM Connect ' . $area . ' call failed: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 120));

            return response()->json(['error' => 'unavailable', 'message' => 'الخدمة غير متاحة حالياً'], 503);
        }
    }
}
