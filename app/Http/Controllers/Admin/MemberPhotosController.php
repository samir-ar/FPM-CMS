<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CouncilMemberLookup;
use App\Support\MemberPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// "Uploaded photos" (owner, 2026-12-03): every photo a member uploaded in the app (app_users.custom_image), next to the
// party photo the CMS has for him (fpm_users.PersonImage), with an Approve button.
// app_users.photo_status: 0 = not approved (waiting), 1 = approved here, 2 = synced to TWH (set by the TWH developer,
// who takes the approved photos and puts them in TWH). A new upload or removing the photo puts it back to 0 (API).
class MemberPhotosController extends Controller
{
    const FILTERS = ['waiting' => 'Waiting for approval', 'approved' => 'Approved', 'synced' => 'Synced to TWH', 'all' => 'All'];

    public function index(Request $request)
    {
        $filter = array_key_exists($request->query('show'), self::FILTERS) ? $request->query('show') : 'waiting';
        $search = trim((string) $request->query('q', ''));

        $query = $this->withPhoto();
        if ($filter === 'waiting') $query->where('photo_status', 0);
        if ($filter === 'approved') $query->where('photo_status', 1);
        if ($filter === 'synced') $query->where('photo_status', 2);

        if ($search !== '') {
            $ids = DB::table('fpm_users')->where('UserFullName', 'like', '%' . $search . '%')->limit(500)->pluck('MemberId')->map(fn($id) => (string) $id)->all();
            $query->where(function ($w) use ($search, $ids) {
                $w->where('member_id', ltrim($search, '0'))->orWhere('member_id', $search)->orWhere('name', 'like', '%' . $search . '%');
                if ($ids) $w->orWhereIn('member_id', $ids);
            });
        }

        $users = $query->orderBy('photo_status')->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(24, ['id', 'member_id', 'name', 'photo_status', 'updated_at'])->withQueryString();

        $memberIds = $users->pluck('member_id')->filter()->map(fn($id) => (string) $id)->unique()->values()->all();
        $details = CouncilMemberLookup::detailsFor($memberIds);
        $withParty = array_flip(DB::table('fpm_users')->whereIn('MemberId', $memberIds)->whereNotNull('PersonImage')
            ->whereRaw('LENGTH(PersonImage) > 0')->pluck('MemberId')->map(fn($id) => (string) $id)->all());

        $counts = [
            'waiting' => $this->withPhoto()->where('photo_status', 0)->count(),
            'approved' => $this->withPhoto()->where('photo_status', 1)->count(),
            'synced' => $this->withPhoto()->where('photo_status', 2)->count(),
        ];
        $counts['all'] = array_sum($counts);

        return view('cms.member_photos.index', [
            'pageTitle' => 'Uploaded photos',
            'users' => $users,
            'details' => $details,
            'withParty' => $withParty,
            'filter' => $filter,
            'filters' => self::FILTERS,
            'counts' => $counts,
            'search' => $search,
        ]);
    }

    // The member's uploaded photo (stored as base64 JPEG by the app upload).
    public function uploaded($id)
    {
        $data = DB::table('app_users')->where('id', $id)->value('custom_image');
        abort_if(empty($data), 404);
        $bytes = base64_decode(preg_replace('#^data:image/[a-z]+;base64,#i', '', trim($data)), true);
        abort_if($bytes === false || $bytes === '', 404);

        return $this->image($bytes);
    }

    // The party photo, fpm_users.PersonImage (raw bytes, sometimes base64 text; old ones cut at 64 KB are repaired).
    public function party($memberId)
    {
        $bytes = DB::table('fpm_users')->where('MemberId', $memberId)->value('PersonImage');
        abort_if(empty($bytes), 404);
        if (strncmp($bytes, "\xFF\xD8", 2) !== 0 && strncmp($bytes, "\x89PNG", 4) !== 0) {
            $bytes = base64_decode(preg_replace('#^data:image/[a-z]+;base64,#i', '', trim($bytes)), true);
            abort_if($bytes === false || $bytes === '', 404);
        }

        return $this->image(MemberPhoto::servable($bytes));
    }

    // Approve one uploaded photo: 0 -> 1. Only a photo that is there and still waiting.
    public function approve($id)
    {
        $changed = DB::table('app_users')->where('id', $id)->whereNull('deleted_at')
            ->whereNotNull('custom_image')->where('custom_image', '!=', '')->where('photo_status', 0)
            ->update(['photo_status' => 1]);

        $name = DB::table('app_users')->where('id', $id)->value('name');

        return $changed
            ? redirect()->back()->with('message', 'Photo of "' . $name . '" approved. It is now waiting for the TWH sync.')
            : redirect()->back()->withErrors('Nothing changed: this photo is not waiting for approval any more.');
    }

    // Decline one uploaded photo (owner, 2026-12-15): the photo is REMOVED, the same as when the member removes it in the app
    // (custom_image NULL, photo_status 0); the member is back to the party photo and may upload another. Only a photo that is
    // still waiting: an approved or TWH-synced one is never touched here.
    public function decline($id)
    {
        $name = DB::table('app_users')->where('id', $id)->value('name');
        $changed = DB::table('app_users')->where('id', $id)->whereNull('deleted_at')
            ->whereNotNull('custom_image')->where('custom_image', '!=', '')->where('photo_status', 0)
            ->update(['custom_image' => null, 'photo_status' => 0]);

        return $changed
            ? redirect()->back()->with('message', 'Photo of "' . $name . '" removed. The member can upload another one.')
            : redirect()->back()->withErrors('Nothing changed: this photo is not waiting for approval any more.');
    }

    private function withPhoto()
    {
        return DB::table('app_users')->whereNull('deleted_at')->whereNotNull('custom_image')->where('custom_image', '!=', '');
    }

    private function image(string $bytes)
    {
        return response($bytes, 200)
            ->header('Content-Type', strncmp($bytes, "\x89PNG", 4) === 0 ? 'image/png' : 'image/jpeg')
            ->header('Cache-Control', 'private, max-age=600');
    }
}
