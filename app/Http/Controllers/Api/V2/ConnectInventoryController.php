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
}
