<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AcademyNotifier;
use App\Support\TalentNotifier;
use App\V2\AcademyCourse;
use App\V2\AcademyFormItem;
use App\V2\AcademyRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// FPM Academy in the CMS (2026-12-04): the courses (brochure picture / PDF, texts, extra information lines, registration
// dates and seats, who gets the e-mails, published or not), each course's extra registration questions, and the
// registrations with a spreadsheet download. Files are kept on the server's private disk; the app gets them through the
// API (published courses only).
class AcademyCoursesController extends Controller
{
    const MAX_QUESTIONS = 40;
    const MAX_INFO = 30;

    public function index()
    {
        $courses = AcademyCourse::withCount('registrations')->orderBy('sort_order')->orderByDesc('id')->get();

        return view('cms.academy.index', ['pageTitle' => 'FPM Academy', 'courses' => $courses]);
    }

    public function create()
    {
        return view('cms.academy.edit', ['pageTitle' => 'FPM Academy: new course', 'course' => new AcademyCourse(['is_published' => false, 'audience' => 'all']), 'items' => collect(), 'inputs' => AcademyFormItem::INPUTS]);
    }

    public function edit($id)
    {
        $course = AcademyCourse::findOrFail($id);

        return view('cms.academy.edit', ['pageTitle' => 'FPM Academy: ' . $course->title, 'course' => $course, 'items' => $course->formItems, 'inputs' => AcademyFormItem::INPUTS]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new AcademyCourse());
    }

    public function update(Request $request, $id)
    {
        return $this->save($request, AcademyCourse::findOrFail($id));
    }

    private function save(Request $request, AcademyCourse $course)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:20000',
            'place' => 'nullable|string|max:255',
            'audience' => 'required|in:all,members',
            'registration_opens_at' => 'nullable|date',
            'registration_closes_at' => 'nullable|date',
            'seats' => 'nullable|integer|min:1|max:100000',
            'notify_emails' => 'nullable|string|max:2000',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:8192',
            'pdf' => 'nullable|file|mimes:pdf|max:20480',
        ], [], ['image' => 'brochure picture', 'pdf' => 'brochure PDF']);

        if ($request->registration_opens_at && $request->registration_closes_at
            && strtotime($request->registration_opens_at) >= strtotime($request->registration_closes_at)) {
            return back()->withInput()->withErrors(['registration_opens_at' => 'Registration must open before it closes.']);
        }
        if ($bad = TalentNotifier::invalid($request->notify_emails)) {
            return back()->withInput()->withErrors(['notify_emails' => 'Not a valid e-mail address: ' . implode(', ', $bad)]);
        }

        // the information lines (label + value), empty rows dropped
        $info = [];
        foreach (array_values((array) $request->input('info', [])) as $line) {
            $label = trim((string) ($line['label'] ?? ''));
            $value = trim((string) ($line['value'] ?? ''));
            if ($label === '' && $value === '') continue;
            if ($label === '') return back()->withInput()->withErrors(['info' => 'Every information line needs a title (the value can be empty).']);
            $info[] = ['label' => mb_substr($label, 0, 191), 'value' => mb_substr($value, 0, 2000)];
        }
        if (count($info) > self::MAX_INFO) return back()->withInput()->withErrors(['info' => 'At most ' . self::MAX_INFO . ' information lines.']);

        // the extra registration questions
        $rows = array_values((array) $request->input('items', []));
        if (count($rows) > self::MAX_QUESTIONS) return back()->withInput()->withErrors(['items' => 'At most ' . self::MAX_QUESTIONS . ' questions.']);
        foreach ($rows as $n => $row) {
            if (!empty($row['delete'])) continue;
            if (trim((string) ($row['label'] ?? '')) === '') return back()->withInput()->withErrors(['items' => 'Question ' . ($n + 1) . ': the question text cannot be empty.']);
            if (($row['input'] ?? 'text') === 'dropdown' && count(array_filter(array_map('trim', preg_split('/\R/u', (string) ($row['options'] ?? '')) ?: []))) < 2) {
                return back()->withInput()->withErrors(['items' => 'Question ' . ($n + 1) . ': a pick-from-a-list question needs at least two choices (one per line).']);
            }
        }

        DB::transaction(function () use ($request, $course, $info, $rows) {
            $course->fill([
                'title' => trim($request->title),
                'summary' => $request->summary ?: null,
                'description' => $request->description ?: null,
                'place' => $request->place ?: null,
                'audience' => $request->audience,
                'registration_opens_at' => $request->registration_opens_at ?: null,
                'registration_closes_at' => $request->registration_closes_at ?: null,
                'seats' => $request->seats ?: null,
                'registration_paused' => $request->boolean('registration_paused'),
                'notify_emails' => implode(', ', TalentNotifier::parse($request->notify_emails)) ?: null,
                'is_published' => $request->boolean('is_published'),
                'sort_order' => (int) $request->input('sort_order', 0),
                'info_json' => $info ? json_encode($info, JSON_UNESCAPED_UNICODE) : null,
            ])->save();

            foreach (['image', 'pdf'] as $kind) {
                $col = $kind . '_path';
                if ($request->boolean('remove_' . $kind) && $course->$col) {
                    Storage::disk('local')->delete($course->$col);
                    $course->$col = null;
                    if ($kind === 'pdf') $course->pdf_name = null;
                }
                if ($request->hasFile($kind)) {
                    $f = $request->file($kind);
                    if ($course->$col) Storage::disk('local')->delete($course->$col);
                    $ext = strtolower($f->getClientOriginalExtension() ?: $f->extension() ?: ($kind === 'pdf' ? 'pdf' : 'jpg'));
                    $course->$col = $f->storeAs('academy/courses/' . $course->id, $kind . '_' . bin2hex(random_bytes(6)) . '.' . $ext, 'local');
                    if ($kind === 'pdf') $course->pdf_name = mb_substr($f->getClientOriginalName(), 0, 191);
                }
            }
            $course->save();

            $existing = $course->formItems()->get()->keyBy('id');
            $order = 0;
            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                $item = $id ? $existing->get($id) : null;
                if (!empty($row['delete'])) {
                    if ($item) $item->delete();
                    continue;
                }
                $order += 10;
                $input = array_key_exists($row['input'] ?? '', AcademyFormItem::INPUTS) ? $row['input'] : 'text';
                $item = $item ?: new AcademyFormItem(['course_id' => $course->id, 'key' => 'q_' . Str::lower(Str::random(8))]);
                $item->fill([
                    'label' => mb_substr(trim($row['label']), 0, 255),
                    'hint' => trim((string) ($row['hint'] ?? '')) ?: null,
                    'input' => $input,
                    'options' => $input === 'dropdown' ? implode("\n", array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ($row['options'] ?? '')) ?: [])))) : null,
                    'required' => !empty($row['required']),
                    'is_active' => !empty($row['active']),
                    'sort_order' => $order,
                ])->save();
            }
        });

        return redirect()->route('admin.academy-courses.edit', $course->id)->with('message', 'Saved.' . ($course->is_published ? ' The course is shown in the app.' : ' The course is NOT published: the app does not show it yet.'));
    }

    public function destroy($id)
    {
        $course = AcademyCourse::findOrFail($id);
        $course->delete();   // soft delete: the course and its registrations stay in the database

        return redirect()->route('admin.academy-courses.index')->with('message', '"' . $course->title . '" was deleted (its registrations are kept).');
    }

    // the brochure picture / PDF for the CMS (published or not)
    public function file($id, $kind)
    {
        $course = AcademyCourse::withTrashed()->findOrFail($id);
        $path = $kind === 'pdf' ? $course->pdf_path : $course->image_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => $kind === 'pdf' ? 'application/pdf' : (Storage::disk('local')->mimeType($path) ?: 'image/jpeg'),
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    public function testEmail($id)
    {
        $course = AcademyCourse::findOrFail($id);
        $to = TalentNotifier::parse($course->notify_emails);
        if (!$to) return back()->withErrors(['No e-mail address is set on this course. Add one and save first.']);

        $fake = new AcademyRegistration(['course_id' => $course->id, 'name' => 'Test person', 'phone' => '96100000000', 'is_guest' => false, 'member_id' => '0']);
        $fake->created_at = now();
        $ok = AcademyNotifier::send($fake, true);

        return $ok ? back()->with('message', 'Test e-mail sent to ' . implode(', ', $to) . '.')
            : back()->withErrors(['The test e-mail could not be sent. Check the mail settings (the error is in the log).']);
    }

    // ---------------------------------------------------------------- registrations

    public function registrations($id)
    {
        $course = AcademyCourse::withTrashed()->findOrFail($id);
        $rows = AcademyRegistration::where('course_id', $course->id)->orderByDesc('id')->paginate(50);

        return view('cms.academy.registrations', ['pageTitle' => 'FPM Academy registrations: ' . $course->title, 'course' => $course, 'rows' => $rows]);
    }

    public function export($id)
    {
        $course = AcademyCourse::withTrashed()->findOrFail($id);
        $questions = $course->formItems;
        $rows = AcademyRegistration::where('course_id', $course->id)->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows, $questions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // so Excel reads the Arabic correctly
            fputcsv($out, array_merge(['ID', 'Date', 'Who', 'Member ID', 'Name', 'Phone', 'Email', 'District', 'Town'], $questions->pluck('label')->all()));
            foreach ($rows as $r) {
                $answers = collect($r->answers())->keyBy('key');
                $files = collect($r->files())->keyBy('key');
                fputcsv($out, array_merge(
                    [$r->id, $r->created_at, $r->is_guest ? 'Guest' : 'Member', $r->member_id, $r->name, $r->phone, $r->email, $r->district, $r->town],
                    $questions->map(fn ($q) => $q->input === 'file' ? ($files[$q->key]['name'] ?? '') : ($answers[$q->key]['value'] ?? ''))->all()
                ));
            }
            fclose($out);
        }, 'fpm-academy-' . $course->id . '-' . date('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // a file a person uploaded with the registration (private)
    public function registrationFile($id, $key)
    {
        $r = AcademyRegistration::findOrFail($id);
        $f = collect($r->files())->firstWhere('key', $key);
        abort_unless($f && Storage::disk('local')->exists($f['path']), 404);

        return Storage::disk('local')->download($f['path'], $f['name'] ?? basename($f['path']));
    }
}
