<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectRooms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Room booking (حجز القاعات) in the app (2026-12-18). Same rules as Inventory: the member id comes from the signed-in account, our
// table (perms.rooms.view) says whether the door is open, FPM Connect checks the real rule on every call and its answer is handed on
// unchanged (the app needs perms, actions, versions). Only the query keys listed here are forwarded: FPM Connect refuses unknown ones (422).
class ConnectRoomsController extends ConnectController
{
    const DATE = 'date_format:Y-m-d';
    const TIME = ['regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/'];

    private function pass(Request $request, array $rules, callable $go)
    {
        return $this->guarded($request, Validator::make($request->all(), $rules), $go, 'view', 'rooms');
    }

    private function only(Request $request, array $keys): array
    {
        return array_filter($request->only($keys), fn($x) => $x !== null && $x !== '');
    }

    public function index(Request $request, ConnectRooms $rooms)
    {
        return $this->pass($request, ['status' => ['nullable', 'regex:/^[a-z_]{1,20}$/'], 'from' => 'nullable|' . self::DATE, 'to' => 'nullable|' . self::DATE,
            'department_id' => 'nullable|integer|min:1', 'page' => 'nullable|integer|min:1|max:100000'],
            fn($m) => response()->json($rooms->read($m, '', $this->only($request, ['status', 'from', 'to', 'department_id', 'page']))));
    }

    public function detail(Request $request, ConnectRooms $rooms)
    {
        return $this->pass($request, ['id' => 'required|integer|min:1'],
            fn($m) => response()->json($rooms->read($m, '/bookings/' . (int) $request->input('id'))));
    }

    public function bookingRooms(Request $request, ConnectRooms $rooms)
    {
        return $this->pass($request, ['id' => 'required|integer|min:1'],
            fn($m) => response()->json($rooms->read($m, '/bookings/' . (int) $request->input('id') . '/rooms')));
    }

    public function halls(Request $request, ConnectRooms $rooms)
    {
        return $this->pass($request, [], fn($m) => response()->json($rooms->read($m, '/halls')));
    }

    public function schedule(Request $request, ConnectRooms $rooms)
    {
        return $this->pass($request, ['date' => 'nullable|' . self::DATE],
            fn($m) => response()->json($rooms->read($m, '/schedule', $this->only($request, ['date']))));
    }

    // 2026-12-18: the active departments a room manager may book for (FPM Connect answers 403 unless the account has book_direct)
    public function departments(Request $request, ConnectRooms $rooms)
    {
        return $this->guarded($request, Validator::make($request->all(), []), fn($m) => response()->json($rooms->read($m, '/departments')), 'book_direct', 'rooms');
    }

    public function availability(Request $request, ConnectRooms $rooms)
    {
        return $this->pass($request, ['date' => 'required|' . self::DATE, 'start' => array_merge(['required'], self::TIME), 'end' => array_merge(['required'], self::TIME), 'attendees' => 'required|integer|min:1|max:1000'],
            fn($m) => response()->json($rooms->read($m, '/availability', $this->only($request, ['date', 'start', 'end', 'attendees']))));
    }

    // ======== writes: sealed + signed by the app, one Idempotency-Key per action. FPM Connect decides who may. ========
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    private function change(Request $request, array $rules, string $need, callable $go)
    {
        $v = Validator::make($request->all(), $rules + ['idempotency_key' => self::UUID_V4]);

        return $this->guarded($request, $v, fn($m) => response()->json($go($m, strtolower((string) $request->input('idempotency_key'))), 201), $need, 'rooms');
    }

    private function text(Request $request, string $key): ?string
    {
        $x = $request->input($key);

        return $x === null ? null : trim((string) $x);
    }

    private function path(Request $request, string $tail): string
    {
        return '/bookings/' . (int) $request->input('id') . '/' . $tail;
    }

    private const BOOKING = ['id' => 'required|integer|min:1', 'version' => 'required|integer|min:1'];

    public function request(Request $request, ConnectRooms $rooms)
    {
        $rules = ['date' => 'required|' . self::DATE, 'start' => array_merge(['required'], self::TIME), 'end' => array_merge(['required'], self::TIME),
            'attendees' => 'required|integer|min:1|max:1000', 'purpose' => 'required|string|min:1|max:255', 'notes' => 'present|nullable|string|max:1000'];

        return $this->change($request, $rules, 'write', fn($m, $key) => $rooms->write($m, '/bookings', $key, [
            'date' => $request->input('date'), 'start' => $request->input('start'), 'end' => $request->input('end'),
            'attendees' => (int) $request->input('attendees'), 'purpose' => trim((string) $request->input('purpose')), 'notes' => $this->text($request, 'notes')]));
    }

    // 2026-12-18: a room manager books straight into a room; the booking comes back already approved. All keys are required (notes may be null).
    public function bookDirect(Request $request, ConnectRooms $rooms)
    {
        $rules = ['date' => 'required|' . self::DATE, 'start' => array_merge(['required'], self::TIME), 'end' => array_merge(['required'], self::TIME),
            'attendees' => 'required|integer|min:1|max:1000', 'purpose' => 'required|string|min:1|max:255', 'notes' => 'present|nullable|string|max:1000',
            'department_id' => 'required|integer|min:1', 'room_id' => 'required|integer|min:1'];

        return $this->change($request, $rules, 'book_direct', fn($m, $key) => $rooms->write($m, '/bookings/direct', $key, [
            'date' => $request->input('date'), 'start' => $request->input('start'), 'end' => $request->input('end'),
            'attendees' => (int) $request->input('attendees'), 'purpose' => trim((string) $request->input('purpose')), 'notes' => $this->text($request, 'notes'),
            'department_id' => (int) $request->input('department_id'), 'room_id' => (int) $request->input('room_id')]));
    }

    public function headApprove(Request $request, ConnectRooms $rooms)
    {
        return $this->change($request, self::BOOKING, 'approve_department',
            fn($m, $key) => $rooms->write($m, $this->path($request, 'head-approve'), $key, ['version' => (int) $request->input('version')]));
    }

    public function headDecline(Request $request, ConnectRooms $rooms)
    {
        return $this->change($request, self::BOOKING + ['reason' => 'required|string|min:1|max:1000'], 'approve_department',
            fn($m, $key) => $rooms->write($m, $this->path($request, 'head-decline'), $key, ['version' => (int) $request->input('version'), 'reason' => trim((string) $request->input('reason'))]));
    }

    public function approve(Request $request, ConnectRooms $rooms)
    {
        return $this->change($request, self::BOOKING + ['room_id' => 'required|integer|min:1'], 'manage',
            fn($m, $key) => $rooms->write($m, $this->path($request, 'approve'), $key, ['version' => (int) $request->input('version'), 'room_id' => (int) $request->input('room_id')]));
    }

    public function decline(Request $request, ConnectRooms $rooms)
    {
        return $this->change($request, self::BOOKING + ['reason' => 'required|string|min:1|max:1000'], 'manage',
            fn($m, $key) => $rooms->write($m, $this->path($request, 'decline'), $key, ['version' => (int) $request->input('version'), 'reason' => trim((string) $request->input('reason'))]));
    }

    public function reassign(Request $request, ConnectRooms $rooms)
    {
        return $this->change($request, self::BOOKING + ['room_id' => 'required|integer|min:1'], 'manage',
            fn($m, $key) => $rooms->write($m, $this->path($request, 'reassign'), $key, ['version' => (int) $request->input('version'), 'room_id' => (int) $request->input('room_id')]));
    }

    // the reason may be null (the requester / its head); FPM Connect asks for it when the Secretariat cancels another department's request
    public function cancel(Request $request, ConnectRooms $rooms)
    {
        return $this->change($request, self::BOOKING + ['reason' => 'present|nullable|string|max:1000'], 'write',
            fn($m, $key) => $rooms->write($m, $this->path($request, 'cancel'), $key, ['version' => (int) $request->input('version'), 'reason' => $this->text($request, 'reason')]));
    }

    public function hallCreate(Request $request, ConnectRooms $rooms)
    {
        $rules = ['name' => 'required|string|min:1|max:150', 'location' => 'present|nullable|string|max:255', 'capacity' => 'required|integer|min:1|max:1000', 'notes' => 'present|nullable|string|max:500'];

        return $this->change($request, $rules, 'manage', fn($m, $key) => $rooms->write($m, '/halls', $key, [
            'name' => trim((string) $request->input('name')), 'location' => $this->text($request, 'location'),
            'capacity' => (int) $request->input('capacity'), 'notes' => $this->text($request, 'notes')]));
    }

    public function hallUpdate(Request $request, ConnectRooms $rooms)
    {
        $rules = ['id' => 'required|integer|min:1', 'name' => 'required|string|min:1|max:150', 'location' => 'present|nullable|string|max:255',
            'capacity' => 'required|integer|min:1|max:1000', 'notes' => 'present|nullable|string|max:500', 'is_active' => 'required|boolean'];

        return $this->change($request, $rules, 'manage', fn($m, $key) => $rooms->write($m, '/halls/' . (int) $request->input('id'), $key, [
            'name' => trim((string) $request->input('name')), 'location' => $this->text($request, 'location'), 'capacity' => (int) $request->input('capacity'),
            'notes' => $this->text($request, 'notes'), 'is_active' => filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)], 'PUT'));
    }
}
