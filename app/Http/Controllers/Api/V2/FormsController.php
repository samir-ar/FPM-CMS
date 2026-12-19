<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Traits\ResponseTrait;
use App\Support\FormEngine;
use App\V2\AppForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

// Forms in the app (2026-12-20): members only. A member sees the published, open forms made for all members or for one of
// his groups, answers them page by page, and the server re-checks every answer (see FormEngine).
class FormsController extends Controller
{
    use ResponseTrait;

    private function visible(Request $request)
    {
        $user = $request->user ?? null;
        if (!$user) {
            return null;
        }
        $groups = (array) ($request->groups ?? []);

        return fn (AppForm $f) => $f->isOpen() && $f->visibleTo($groups);
    }

    public function index(Request $request)
    {
        $ok = $this->visible($request);
        if (!$ok) {
            return $this->api_error_response('unauthorized', 401, 'يرجى تسجيل الدخول');
        }
        $user = $request->user;

        $forms = AppForm::where('is_published', true)->orderByDesc('id')->get()->filter($ok)->map(fn (AppForm $f) => [
            'id' => $f->id,
            'title' => $f->title,
            'description' => $f->description,
            'closes_at' => $f->closes_at ? $f->closes_at->toIso8601String() : null,
            'answered' => FormEngine::alreadyAnswered($f, $user->member_id),
        ])->values();

        return response()->json(['forms' => $forms]);
    }

    public function show(Request $request)
    {
        $ok = $this->visible($request);
        if (!$ok) {
            return $this->api_error_response('unauthorized', 401, 'يرجى تسجيل الدخول');
        }
        $form = AppForm::find((int) $request->input('form_id'));
        if (!$form || !$ok($form)) {
            return $this->api_error_response('not_found', 101, 'النموذج غير متوفر');
        }

        return response()->json(FormEngine::structure($form) + ['answered' => FormEngine::alreadyAnswered($form, $request->user->member_id)]);
    }

    public function submit(Request $request)
    {
        $ok = $this->visible($request);
        if (!$ok) {
            return $this->api_error_response('unauthorized', 401, 'يرجى تسجيل الدخول');
        }
        $v = Validator::make($request->all(), [
            'form_id' => 'required|integer',
            'answers' => 'nullable|array|max:300',
            'answers.*.question_id' => 'required|integer',
            'answers.*.option_ids' => 'nullable|array|max:100',
            'answers.*.option_ids.*' => 'integer',
            'answers.*.other_text' => 'nullable|string|max:2000',
            'answers.*.text' => 'nullable|string|max:20000',
            'answers.*.number' => 'nullable|numeric',
        ]);
        if ($v->fails()) {
            return $this->api_error_response('missing_parameters', 101, 'الأجوبة غير صالحة');
        }

        $form = AppForm::find((int) $request->input('form_id'));
        if (!$form || !$ok($form)) {
            return $this->api_error_response('not_found', 101, 'النموذج غير متوفر أو أُغلق');
        }
        $user = $request->user;

        $answers = [];
        foreach ((array) $request->input('answers', []) as $a) {
            $answers[(int) $a['question_id']] = $a;
        }

        [$error, $rows] = FormEngine::check($form, $answers);
        if ($error) {
            return $this->api_error_response('invalid_answer', 102, $error);
        }

        // a second tap must not send twice
        $lock = 'form-submit:' . $form->id . ':' . $user->id;
        if (!Cache::add($lock, 1, 10)) {
            return response()->json(['success' => true, 'duplicate' => true, 'message' => $form->thank_you ?: 'شكراً، تم استلام إجاباتك']);
        }

        $result = FormEngine::save($form, $user, $rows);
        if ($result === 'duplicate') {
            return $this->api_error_response('already_answered', 103, 'لقد أجبت على هذا النموذج من قبل');
        }

        return response()->json(['success' => true, 'message' => $form->thank_you ?: 'شكراً، تم استلام إجاباتك']);
    }
}
