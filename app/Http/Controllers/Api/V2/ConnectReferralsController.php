<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectReferrals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Referrals in the app: view, comment, transfer, status changes (2026-12-07). Same rules as Meeting Minutes (ConnectController): the member id comes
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
