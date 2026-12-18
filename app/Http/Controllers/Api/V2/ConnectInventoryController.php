<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Inventory (الجردة) in the app, read side (2026-12-18). Same rules as the other FPM Connect areas: the member id comes from the
// signed-in account, our table (perms.inventory.view) says whether the door is open, FPM Connect checks the real rule on every call.
// Only the query keys listed here are forwarded, because FPM Connect refuses unknown ones (422).
class ConnectInventoryController extends ConnectController
{
    const UNIT = ['nullable', 'regex:/^[dlw][0-9]{1,9}$/'];
    const KINDS = 'departments,locals,depots';

    private function pass(Request $request, array $rules, callable $go)
    {
        return $this->guarded($request, Validator::make($request->all(), $rules), $go, 'view', 'inventory');
    }

    private function only(Request $request, array $keys): array
    {
        return array_filter($request->only($keys), fn($x) => $x !== null && $x !== '');
    }

    public function home(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['round_id' => 'nullable|integer|min:1'],
            fn($m) => response()->json($inv->read($m, '', $this->only($request, ['round_id']))));
    }

    public function count(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['round_id' => 'required|integer|min:1', 'kind' => 'required|in:' . self::KINDS, 'id' => 'required|integer|min:1'],
            fn($m) => response()->json($inv->read($m, '/rounds/' . (int) $request->input('round_id') . '/' . $request->input('kind') . '/' . (int) $request->input('id'))));
    }

    public function items(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['scope' => 'nullable|in:all'],
            fn($m) => response()->json($inv->read($m, '/items', $this->only($request, ['scope']))));
    }

    public function locals(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['round_id' => 'required|integer|min:1', 'department_id' => 'required|integer|min:1'],
            fn($m) => response()->json($inv->read($m, '/rounds/' . (int) $request->input('round_id') . '/departments/' . (int) $request->input('department_id') . '/locals')));
    }

    public function report(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['round_id' => 'required|integer|min:1'],
            fn($m) => response()->json($inv->read($m, '/rounds/' . (int) $request->input('round_id') . '/report')));
    }

    public function compare(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['from' => 'required|integer|min:1', 'to' => 'required|integer|min:1', 'unit' => self::UNIT],
            fn($m) => response()->json($inv->read($m, '/compare', $this->only($request, ['from', 'to', 'unit']))));
    }

    public function stock(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['unit' => self::UNIT],
            fn($m) => response()->json($inv->read($m, '/stock', $this->only($request, ['unit']))));
    }

    public function movements(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, ['type' => 'nullable|in:purchase,transfer,write_off', 'item_id' => 'nullable|integer|min:1', 'unit' => self::UNIT, 'page' => 'nullable|integer|min:1|max:100000'],
            fn($m) => response()->json($inv->read($m, '/movements', $this->only($request, ['type', 'item_id', 'unit', 'page']))));
    }

    public function units(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, [], fn($m) => response()->json($inv->read($m, '/units')));
    }

    public function depots(Request $request, ConnectInventory $inv)
    {
        return $this->pass($request, [], fn($m) => response()->json($inv->read($m, '/depots')));
    }

    // an xlsx / pdf of one read, streamed through the same checks (never a public link, never cached)
    public function export(Request $request, ConnectInventory $inv)
    {
        $rules = [
            'what' => 'required|in:stock,compare,report,count', 'format' => 'required|in:xlsx,pdf',
            'unit' => self::UNIT, 'from' => 'nullable|integer|min:1', 'to' => 'nullable|integer|min:1',
            'round_id' => 'nullable|integer|min:1', 'kind' => 'nullable|in:' . self::KINDS, 'id' => 'nullable|integer|min:1',
        ];
        $what = (string) $request->input('what');
        foreach (['compare' => ['from', 'to'], 'report' => ['round_id'], 'count' => ['round_id', 'kind', 'id']][$what] ?? [] as $k) {
            $rules[$k] = 'required|' . ($k === 'kind' ? 'in:' . self::KINDS : 'integer|min:1');
        }

        return $this->pass($request, $rules, function ($m) use ($request, $inv, $what) {
            $f = (string) $request->input('format');
            $round = (int) $request->input('round_id');
            [$path, $query] = match ($what) {
                'stock' => ['/stock/export/' . $f, $this->only($request, ['unit'])],
                'compare' => ['/compare/export/' . $f, $this->only($request, ['from', 'to', 'unit'])],
                'report' => ['/rounds/' . $round . '/report/export/' . $f, []],
                default => ['/rounds/' . $round . '/' . $request->input('kind') . '/' . (int) $request->input('id') . '/export/' . $f, []],
            };

            return $this->streamFile($inv->download($m, $path, $query));
        });
    }

    // ======== writes (2026-12-18): sealed + signed by the app, one Idempotency-Key per action. FPM Connect decides who may. ========
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];
    const UNIT_KEY = ['required', 'regex:/^[dlw][0-9]{1,9}$/'];

    private function change(Request $request, array $rules, string $need, callable $go)
    {
        $v = Validator::make($request->all(), $rules + ['idempotency_key' => self::UUID_V4]);

        return $this->guarded($request, $v, fn($m) => response()->json($go($m, strtolower((string) $request->input('idempotency_key'))), 201), $need, 'inventory');
    }

    private function countPath(Request $request): string
    {
        return '/rounds/' . (int) $request->input('round_id') . '/' . $request->input('kind') . '/' . (int) $request->input('id');
    }

    private const COUNT = ['round_id' => 'required|integer|min:1', 'kind' => 'required|in:departments,locals,depots', 'id' => 'required|integer|min:1'];

    // the WHOLE form in one go: a line left out is removed. null = not counted, 0 = none: kept apart, never turned into each other.
    public function save(Request $request, ConnectInventory $inv)
    {
        $rules = self::COUNT + [
            'version' => 'required|integer|min:0', 'lines' => 'present|array|max:500',
            'lines.*.item_id' => 'required|integer|min:1', 'lines.*.qty_good' => 'present|nullable|integer|min:0|max:100000',
            'lines.*.qty_broken' => 'present|nullable|integer|min:0|max:100000', 'lines.*.notes' => 'present|nullable|string|max:500',
        ];

        return $this->change($request, $rules, 'write', function ($m, $key) use ($request, $inv) {
            $lines = array_map(fn($l) => [
                'item_id' => (int) $l['item_id'],
                'qty_good' => $l['qty_good'] === null ? null : (int) $l['qty_good'],
                'qty_broken' => $l['qty_broken'] === null ? null : (int) $l['qty_broken'],
                'notes' => $l['notes'] === null ? null : (string) $l['notes'],
            ], array_values((array) $request->input('lines')));

            return $inv->write($m, $this->countPath($request), $key, ['version' => (int) $request->input('version'), 'lines' => $lines], 'PUT');
        });
    }

    public function submit(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, self::COUNT + ['version' => 'required|integer|min:0'], 'write',
            fn($m, $key) => $inv->write($m, $this->countPath($request) . '/submit', $key, ['version' => (int) $request->input('version')]));
    }

    public function approve(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, self::COUNT + ['version' => 'required|integer|min:0'], 'write',
            fn($m, $key) => $inv->write($m, $this->countPath($request) . '/approve', $key, ['version' => (int) $request->input('version')]));
    }

    public function returnCount(Request $request, ConnectInventory $inv)
    {
        $rules = self::COUNT + ['version' => 'required|integer|min:0', 'reason' => 'required|string|min:1|max:1000'];

        return $this->change($request, $rules, 'write',
            fn($m, $key) => $inv->write($m, $this->countPath($request) . '/return', $key, ['version' => (int) $request->input('version'), 'reason' => trim((string) $request->input('reason'))]));
    }

    public function prices(Request $request, ConnectInventory $inv)
    {
        $rules = self::COUNT + ['prices' => 'required|array|min:1|max:500', 'prices.*.item_id' => 'required|integer|min:1', 'prices.*.unit_price' => ['present', 'nullable', 'numeric', 'min:0', 'max:100000000', 'regex:/^\d+(\.\d{1,2})?$/']];

        return $this->change($request, $rules, 'manage', function ($m, $key) use ($request, $inv) {
            $prices = array_map(fn($p) => ['item_id' => (int) $p['item_id'], 'unit_price' => $p['unit_price'] === null ? null : (float) $p['unit_price']], array_values((array) $request->input('prices')));

            return $inv->write($m, $this->countPath($request) . '/prices', $key, ['prices' => $prices], 'PUT');
        });
    }

    public function itemSuggest(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['name' => 'required|string|min:1|max:150'], 'write',
            fn($m, $key) => $inv->write($m, '/items/suggest', $key, ['name' => trim((string) $request->input('name'))]));
    }

    public function itemCreate(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['name' => 'required|string|min:1|max:150', 'category' => 'required|string|min:1|max:100'], 'manage',
            fn($m, $key) => $inv->write($m, '/items', $key, ['name' => trim((string) $request->input('name')), 'category' => trim((string) $request->input('category'))]));
    }

    public function itemUpdate(Request $request, ConnectInventory $inv)
    {
        $rules = ['item_id' => 'required|integer|min:1', 'name' => 'required|string|min:1|max:150', 'category' => 'required|string|min:1|max:100', 'is_active' => 'required|boolean'];

        return $this->change($request, $rules, 'manage', fn($m, $key) => $inv->write($m, '/items/' . (int) $request->input('item_id'), $key,
            ['name' => trim((string) $request->input('name')), 'category' => trim((string) $request->input('category')), 'is_active' => filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)], 'PUT'));
    }

    public function itemMerge(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['item_id' => 'required|integer|min:1', 'into_item_id' => 'required|integer|min:1|different:item_id'], 'manage',
            fn($m, $key) => $inv->write($m, '/items/' . (int) $request->input('item_id') . '/merge', $key, ['into_item_id' => (int) $request->input('into_item_id')]));
    }

    public function itemDelete(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['item_id' => 'required|integer|min:1'], 'manage',
            fn($m, $key) => $inv->write($m, '/items/' . (int) $request->input('item_id'), $key, null, 'DELETE'));
    }

    public function roundCreate(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['title' => 'required|string|min:1|max:150', 'year' => 'required|integer|min:2000|max:2100'], 'manage',
            fn($m, $key) => $inv->write($m, '/rounds', $key, ['title' => trim((string) $request->input('title')), 'year' => (int) $request->input('year')]));
    }

    public function roundStatus(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['round_id' => 'required|integer|min:1', 'status' => 'required|in:open,closed'], 'manage',
            fn($m, $key) => $inv->write($m, '/rounds/' . (int) $request->input('round_id') . '/status', $key, ['status' => $request->input('status')], 'PUT'));
    }

    public function localSettings(Request $request, ConnectInventory $inv)
    {
        $rules = ['local_id' => 'required|integer|min:1', 'state' => 'required|in:on,off,shared', 'shares_with_id' => 'present|nullable|integer|min:1'];
        $v = Validator::make($request->all(), $rules + ['idempotency_key' => self::UUID_V4]);
        $v->after(function ($v) use ($request) {
            $shared = $request->input('state') === 'shared';
            if ($shared !== ($request->input('shares_with_id') !== null)) {
                $v->errors()->add('shares_with_id', 'only with shared');
            }
        });

        return $this->guarded($request, $v, fn($m) => response()->json($inv->write($m, '/locals/' . (int) $request->input('local_id') . '/settings', strtolower((string) $request->input('idempotency_key')),
            ['state' => $request->input('state'), 'shares_with_id' => $request->input('shares_with_id') === null ? null : (int) $request->input('shares_with_id')], 'PUT'), 201), 'manage_locals', 'inventory');
    }

    public function movement(Request $request, ConnectInventory $inv)
    {
        $rules = [
            'type' => 'required|in:purchase,transfer,write_off', 'item_id' => 'required|integer|min:1', 'quantity' => 'required|integer|min:1|max:100000',
            'state' => 'required|in:good,broken', 'moved_on' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 day',
            'from' => 'present|nullable|regex:/^[dlw][0-9]{1,9}$/', 'to' => 'present|nullable|regex:/^[dlw][0-9]{1,9}$/',
            'unit_price' => ['present', 'nullable', 'numeric', 'min:0', 'max:100000000', 'regex:/^\d+(\.\d{1,2})?$/'], 'notes' => 'present|nullable|string|max:500',
        ];
        $v = Validator::make($request->all(), $rules + ['idempotency_key' => self::UUID_V4]);
        $v->after(function ($v) use ($request) {
            $t = $request->input('type');
            $from = $request->input('from');
            $to = $request->input('to');
            if (($t === 'purchase' && ($from !== null || $to === null)) || ($t === 'transfer' && ($from === null || $to === null || $from === $to)) || ($t === 'write_off' && ($from === null || $to !== null))) {
                $v->errors()->add('type', 'from/to do not fit the type');
            }
            if ($t !== 'purchase' && $request->input('unit_price') !== null) {
                $v->errors()->add('unit_price', 'purchase only');
            }
        });

        return $this->guarded($request, $v, function ($m) use ($request, $inv) {
            $body = [
                'type' => $request->input('type'), 'item_id' => (int) $request->input('item_id'), 'quantity' => (int) $request->input('quantity'),
                'state' => $request->input('state'), 'moved_on' => $request->input('moved_on'), 'from' => $request->input('from'), 'to' => $request->input('to'),
                'unit_price' => $request->input('unit_price') === null ? null : (float) $request->input('unit_price'),
                'notes' => $request->input('notes') === null ? null : (string) $request->input('notes'),
            ];

            return response()->json($inv->write($m, '/movements', strtolower((string) $request->input('idempotency_key')), $body), 201);
        }, 'manage', 'inventory');
    }

    public function movementCancel(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['movement_id' => 'required|integer|min:1'], 'manage',
            fn($m, $key) => $inv->write($m, '/movements/' . (int) $request->input('movement_id') . '/cancel', $key, []));
    }

    public function depotCreate(Request $request, ConnectInventory $inv)
    {
        return $this->change($request, ['name' => 'required|string|min:1|max:150', 'address' => 'present|nullable|string|max:500'], 'manage_depots',
            fn($m, $key) => $inv->write($m, '/depots', $key, ['name' => trim((string) $request->input('name')), 'address' => $request->input('address') === null ? null : trim((string) $request->input('address'))]));
    }

    public function depotUpdate(Request $request, ConnectInventory $inv)
    {
        $rules = ['depot_id' => 'required|integer|min:1', 'name' => 'required|string|min:1|max:150', 'address' => 'present|nullable|string|max:500', 'is_active' => 'required|boolean'];

        return $this->change($request, $rules, 'manage_depots', fn($m, $key) => $inv->write($m, '/depots/' . (int) $request->input('depot_id'), $key, [
            'name' => trim((string) $request->input('name')), 'address' => $request->input('address') === null ? null : trim((string) $request->input('address')),
            'is_active' => filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)], 'PUT'));
    }
}
