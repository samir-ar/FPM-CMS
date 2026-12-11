<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectLocalBodies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Local bodies (هيئات محلية) in the app (2026-12-11): read + approval decisions + publish. Same rules as the other FPM Connect areas
// (ConnectController): the member id comes from the signed-in account, our table says whether the door is open, FPM Connect checks the
// real role, the stage and the record again.
class ConnectLocalBodiesController extends ConnectController
{
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    public function index(Request $request, ConnectLocalBodies $lb)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json($lb->list($memberId)), 'view', 'local_bodies');
    }

    public function bodies(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'status' => 'nullable|string|max:60', 'search' => 'nullable|string|max:100']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $q = array_filter($request->only(['status', 'search']), fn($x) => $x !== null && $x !== '');
            $d = $lb->bodies($memberId, (int) $request->input('committee_id'), $q);

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'local_bodies');
    }

    public function body(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $d = $lb->body($memberId, (int) $request->input('committee_id'), (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'local_bodies');
    }

    public function history(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1', 'page' => 'nullable|integer|min:1|max:1000']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $h = $lb->history($memberId, (int) $request->input('committee_id'), (int) $request->input('id'), (int) ($request->input('page') ?: 1));

            return $h === null ? response()->json(['error' => 'not_found'], 404) : response()->json($h);
        }, 'view', 'local_bodies');
    }

    public function decision(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'stage' => 'required|in:coordinator,parent,follower,secretariat',
            'decision' => 'required|in:approve,reject',
            'reason' => 'nullable|string|max:1000',
        ]);
        $v->after(function ($v) use ($request) {
            if ($request->input('decision') === 'reject' && trim((string) $request->input('reason')) === '') {
                $v->errors()->add('reason', 'required');
            }
            if ($request->input('decision') === 'approve' && trim((string) $request->input('reason')) !== '') {
                $v->errors()->add('reason', 'not allowed');
            }
        });

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $data = ['stage' => $request->input('stage'), 'decision' => $request->input('decision')];
            if ($request->input('decision') === 'reject') {
                $data['reason'] = trim((string) $request->input('reason'));
            }

            return response()->json($lb->decision($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $data), 201);
        }, 'write', 'local_bodies');
    }

    public function publish(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'date_published' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 year',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            return response()->json($lb->publish($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), ['date_published' => $request->input('date_published')]), 201);
        }, 'write', 'local_bodies');
    }
}
