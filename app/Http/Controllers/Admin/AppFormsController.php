<?php

namespace App\Http\Controllers\Admin;

use App\Exports\FormResponsesExport;
use App\Http\Controllers\Controller;
use App\Support\FormBuilder;
use App\V2\AppForm;
use App\V2\AppFormAnswer;
use App\V2\AppFormResponse;
use App\V2\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

// CMS > Forms: build a questionnaire (sections, questions, jumps), choose who gets it, publish it, read the results.
class AppFormsController extends Controller
{
    public function index()
    {
        $forms = AppForm::orderByDesc('id')->get();
        $counts = AppFormResponse::selectRaw('form_id, COUNT(*) c')->groupBy('form_id')->pluck('c', 'form_id');

        return view('cms.forms.index')->with(['layout' => 'layouts.cms', 'forms' => $forms, 'counts' => $counts]);
    }

    public function create()
    {
        return $this->builder(new AppForm(['audience' => 'all']));
    }

    public function edit($id)
    {
        return $this->builder(AppForm::findOrFail($id));
    }

    private function builder(AppForm $form)
    {
        return view('cms.forms.builder')->with([
            'layout' => 'layouts.cms',
            'form' => $form,
            'structure' => $form->exists ? FormBuilder::toBuilder($form) : ['sections' => []],
            'locked' => $form->exists && $form->responses()->exists(),
            'groups' => Group::all()->pluck('name', 'group_id')->toArray(),
            'selectedGroups' => $form->exists ? $form->groupIds() : [],
            'types' => AppForm::TYPES,
        ]);
    }

    private function rules(): array
    {
        return [
            'title' => 'required|string|max:191',
            'description' => 'nullable|string|max:5000',
            'thank_you' => 'nullable|string|max:1000',
            'audience' => 'required|in:all,groups',
            'groups' => 'nullable|array',
            'groups.*' => 'integer',
            'closes_at' => 'nullable|date',
        ];
    }

    public function store(Request $request)
    {
        return $this->persist($request, new AppForm());
    }

    public function update(Request $request, $id)
    {
        return $this->persist($request, AppForm::findOrFail($id));
    }

    private function persist(Request $request, AppForm $form)
    {
        $request->validate($this->rules());
        if ($request->input('audience') === 'groups' && !$request->input('groups')) {
            return back()->withInput()->withErrors(['Choose at least one group, or choose "All members".']);
        }

        $locked = $form->exists && $form->responses()->exists();
        $structure = null;
        if (!$locked) {
            $structure = json_decode((string) $request->input('structure'), true);
            $problems = is_array($structure) ? FormBuilder::problems($structure) : ['The form structure could not be read. Reload the page and try again.'];
            if ($problems) {
                return back()->withInput()->withErrors($problems);
            }
        }

        DB::transaction(function () use ($request, $form, $structure) {
            $form->fill([
                'title' => trim(strip_tags($request->input('title'))),
                'description' => trim(strip_tags((string) $request->input('description'))) ?: null,
                'thank_you' => trim(strip_tags((string) $request->input('thank_you'))) ?: null,
                'audience' => $request->input('audience'),
                'closes_at' => $request->filled('closes_at') ? \Carbon\Carbon::parse($request->input('closes_at')) : null,
            ]);
            if (!$form->exists) {
                $form->is_published = false;       // a new form starts as a draft
                $form->is_anonymous = (bool) $request->input('is_anonymous');
            } elseif (!$form->responses()->exists()) {
                $form->is_anonymous = (bool) $request->input('is_anonymous');   // never changed once there are answers
            }
            $form->save();

            DB::table('app_form_groups')->where('form_id', $form->id)->delete();
            if ($form->audience === 'groups') {
                foreach (array_unique(array_map('intval', (array) $request->input('groups'))) as $g) {
                    DB::table('app_form_groups')->insert(['form_id' => $form->id, 'group_id' => $g]);
                }
            }
            if ($structure !== null) {
                FormBuilder::save($form, $structure);
            }
        });

        Log::info('app_form_saved', ['id' => $form->id, 'admin_id' => optional($request->user())->id]);

        return redirect()->route('admin.forms.edit', $form->id)->with('message', 'Saved.' . ($form->is_published ? '' : ' The form is still a draft: press "Publish" on the list when it is ready.'));
    }

    public function toggle(Request $request, $id)
    {
        $form = AppForm::findOrFail($id);
        $form->update(['is_published' => !$form->is_published]);
        Log::info('app_form_toggled', ['id' => $form->id, 'published' => $form->is_published, 'admin_id' => optional($request->user())->id]);

        return redirect()->route('admin.forms.index')->with('message', $form->is_published ? 'Published: members who are allowed can see it in the app.' : 'Unpublished: members no longer see it (answers are kept).');
    }

    // a copy without answers (a form that already has answers cannot change its questions)
    public function duplicate(Request $request, $id)
    {
        $src = AppForm::findOrFail($id);
        $copy = DB::transaction(function () use ($src) {
            $c = AppForm::create(['title' => $src->title . ' (copy)', 'description' => $src->description, 'thank_you' => $src->thank_you,
                'audience' => $src->audience, 'is_anonymous' => $src->is_anonymous, 'is_published' => false, 'closes_at' => null]);
            foreach ($src->groupIds() as $g) {
                DB::table('app_form_groups')->insert(['form_id' => $c->id, 'group_id' => $g]);
            }
            FormBuilder::save($c, FormBuilder::toBuilder($src));

            return $c;
        });

        return redirect()->route('admin.forms.edit', $copy->id)->with('message', 'Copy created as a draft.');
    }

    public function destroy(Request $request, $id)
    {
        $form = AppForm::findOrFail($id);
        if ($form->responses()->exists() && $request->input('confirm') !== 'DELETE') {
            return back()->withErrors(['This form has answers. To delete it with all its answers, type DELETE in the box.']);
        }
        DB::transaction(function () use ($form) {
            $resp = AppFormResponse::where('form_id', $form->id)->pluck('id');
            AppFormAnswer::whereIn('response_id', $resp)->delete();
            AppFormResponse::where('form_id', $form->id)->delete();
            $q = DB::table('app_form_questions')->where('form_id', $form->id)->pluck('id');
            DB::table('app_form_options')->whereIn('question_id', $q)->delete();
            DB::table('app_form_questions')->where('form_id', $form->id)->delete();
            DB::table('app_form_sections')->where('form_id', $form->id)->delete();
            DB::table('app_form_groups')->where('form_id', $form->id)->delete();
            $form->delete();
        });
        Log::info('app_form_deleted', ['id' => $id, 'admin_id' => optional($request->user())->id]);

        return redirect()->route('admin.forms.index')->with('message', 'Deleted.');
    }

    public function results($id)
    {
        $form = AppForm::findOrFail($id);
        $questions = $form->questions()->with('options')->get();
        $total = $form->responses()->count();
        $answers = AppFormAnswer::whereIn('response_id', $form->responses()->pluck('id'))->get()->groupBy('question_id');

        $rows = [];
        foreach ($questions as $q) {
            $a = $answers[$q->id] ?? collect();
            $row = ['q' => $q, 'answered' => $a->pluck('response_id')->unique()->count()];
            if ($q->isChoice()) {
                $row['options'] = $q->options->map(fn ($o) => [
                    'label' => $o->label,
                    'count' => $a->where('option_id', $o->id)->count(),
                    'texts' => $a->where('option_id', $o->id)->pluck('text')->filter()->values()->all(),
                ])->all();
            } elseif ($q->type === 'number') {
                $n = $a->pluck('number')->filter(fn ($x) => $x !== null)->map(fn ($x) => (float) $x);
                $row['stats'] = $n->count() ? ['avg' => round($n->avg(), 2), 'min' => $n->min(), 'max' => $n->max()] : null;
            } else {
                $row['texts'] = $a->pluck('text')->filter()->values()->all();
            }
            $rows[] = $row;
        }

        return view('cms.forms.results')->with(['layout' => 'layouts.cms', 'form' => $form, 'total' => $total, 'rows' => $rows]);
    }

    public function export($id)
    {
        $form = AppForm::findOrFail($id);

        return Excel::download(new FormResponsesExport($form), 'form-' . $form->id . '-answers.xlsx');
    }
}
