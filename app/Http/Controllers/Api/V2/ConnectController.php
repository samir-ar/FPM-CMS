<?php

namespace App\Http\Controllers\Api\V2;

use App\ConnectStaffAccess;
use App\Support\ConnectMinutes;
use App\Support\ConnectNoAccess;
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
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $minutes) {
            $q = array_filter([
                'page' => $request->input('page'), 'per_page' => $request->input('per_page'),
                'org_view' => $request->input('org_view'), 'org_scope' => $request->input('org_scope'),
                'department_id' => $request->input('department_id'), 'local_department_id' => $request->input('local_department_id'),
                'title' => $request->input('search'), 'start_date' => $request->input('start_date'), 'end_date' => $request->input('end_date'),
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
        });
    }

    // Fail closed: a guest, a member without Meeting Minutes access in our table, bad input, a refused pass, or any FPM Connect
    // trouble ends as a plain refusal / "unavailable" with no detail.
    private function guarded(Request $request, $validator, callable $go)
    {
        $member = $request->user ?? null;
        $memberId = $member ? MemberId::normalize($member->member_id) : '';
        if ($memberId === '' || !ConnectStaffAccess::visibleFor($memberId)['minutes']['view']) {
            return response()->json(['error' => 'no_access'], 403);
        }
        if ($validator->fails()) {
            return response()->json(['error' => 'invalid_input'], 422);
        }
        try {
            return $go($memberId);
        } catch (ConnectNoAccess $e) {
            return response()->json(['error' => 'no_access'], 403);
        } catch (\Throwable $e) {
            Log::warning('FPM Connect minutes call failed: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 120));

            return response()->json(['error' => 'unavailable', 'message' => 'الخدمة غير متاحة حالياً'], 503);
        }
    }
}
