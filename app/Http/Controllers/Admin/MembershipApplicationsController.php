<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\MembershipNotifier;
use App\Support\TalentNotifier;
use App\V2\MembershipApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Membership Applications: what people sent with "Apply For Membership" in the app, who gets the e-mail, and a Handled mark.
class MembershipApplicationsController extends Controller
{
    public function index(Request $request)
    {
        $q = MembershipApplication::query();
        if (array_key_exists((string) $request->query('status'), MembershipApplication::STATUSES)) {
            $q->where('status', $request->query('status'));
        }
        if ($request->filled('q')) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], trim($request->query('q'))) . '%';
            $q->where(function ($w) use ($term) {
                $w->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('father_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)->orWhere('email', 'like', $term);
            });
        }

        return view('cms.membership.index')->with([
            'layout' => 'layouts.cms',
            'rows' => $q->orderByDesc('id')->paginate(25)->withQueryString(),
            'counts' => MembershipApplication::selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'emails' => (string) DB::table('settings')->value('membership_apply_emails'),
        ]);
    }

    public function show($id)
    {
        return view('cms.membership.show')->with(['layout' => 'layouts.cms', 'a' => MembershipApplication::findOrFail($id)]);
    }

    public function update(Request $request, $id)
    {
        $a = MembershipApplication::findOrFail($id);
        $request->validate(['status' => 'required|in:new,handled', 'note' => 'nullable|string|max:2000']);
        $a->update(['status' => $request->input('status'), 'note' => $request->input('note') ?: null]);
        Log::info('membership_application_updated', ['id' => $a->id, 'admin_id' => optional($request->user())->id]);

        return redirect()->route('admin.membership-applications.show', $a->id)->with('message', 'Saved.');
    }

    // who gets the e-mail
    public function saveEmails(Request $request)
    {
        $text = (string) $request->input('emails');
        $bad = TalentNotifier::invalid($text);
        if ($bad) {
            return back()->withInput()->withErrors(['These are not valid e-mail addresses: ' . implode(', ', $bad)]);
        }
        DB::table('settings')->update(['membership_apply_emails' => implode("\n", TalentNotifier::parse($text)) ?: null]);
        Log::info('membership_emails_updated', ['admin_id' => optional($request->user())->id]);

        return redirect()->route('admin.membership-applications.index')->with('message', 'Saved. New applications are e-mailed to these addresses.');
    }

    // a clearly marked TEST e-mail to the saved addresses
    public function testEmail()
    {
        $to = MembershipNotifier::addresses();
        if (!$to) {
            return back()->withErrors(['Save at least one e-mail address first, then press the test button.']);
        }
        $dummy = new MembershipApplication([
            'first_name' => 'Test', 'father_name' => 'Test', 'last_name' => 'Applicant', 'mother_name' => 'Test Mother', 'birth_date' => '1990-01-01',
            'gender' => 'male', 'phone' => '96170000000', 'email' => 'test@example.org', 'member_type' => 'supporter',
            'reg_district' => 'Test district', 'reg_town' => 'Test town', 'res_country' => 'Lebanon',
        ]);
        $dummy->id = 0;
        $dummy->created_at = now();

        return MembershipNotifier::send($dummy, true)
            ? back()->with('message', 'A test e-mail was sent to: ' . implode(', ', $to) . '. If it does not arrive in a few minutes, check the spam folder or tell the developer.')
            : back()->withErrors(['The test e-mail could not be sent: the mail server refused it. The details are in the server log (membership_notification_failed).']);
    }
}
