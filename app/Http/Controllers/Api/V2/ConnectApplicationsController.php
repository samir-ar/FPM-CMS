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
}
