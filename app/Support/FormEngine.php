<?php

namespace App\Support;

use App\V2\AppForm;
use App\V2\AppFormAnswer;
use App\V2\AppFormResponse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// The rules of a Forms answer (2026-12-20). The app walks the sections itself, but the SERVER decides again: it follows the
// same jumps with the answers it received, checks only the questions the member really reached, and ignores the rest.
class FormEngine
{
    const TEXT_MAX = 500;
    const PARAGRAPH_MAX = 5000;

    // the form as the app needs it: sections in order, each with its questions, options and jumps
    public static function structure(AppForm $form): array
    {
        $sections = $form->sections()->with(['questions.options'])->get();

        return [
            'id' => $form->id,
            'title' => $form->title,
            'description' => $form->description,
            'thank_you' => $form->thank_you,
            'anonymous' => (bool) $form->is_anonymous,
            'sections' => $sections->map(fn ($s) => [
                'id' => $s->id,
                'title' => $s->title,
                'description' => $s->description,
                'next' => ['type' => $s->next_type, 'section_id' => $s->next_section_id],
                'questions' => $s->questions->map(fn ($q) => [
                    'id' => $q->id,
                    'type' => $q->type,
                    'label' => $q->label,
                    'help' => $q->help,
                    'required' => (bool) $q->required,
                    'max_choices' => $q->max_choices,
                    'min' => $q->min_value !== null ? (float) $q->min_value : null,
                    'max' => $q->max_value !== null ? (float) $q->max_value : null,
                    'options' => $q->options->map(fn ($o) => [
                        'id' => $o->id,
                        'label' => $o->label,
                        'allows_text' => (bool) $o->allows_text,
                        'goto' => ['type' => $o->goto_type, 'section_id' => $o->goto_section_id],
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    // The sections the member passes through, given his answers: [section, ...]. After a section the jump is decided by the
    // LAST single-choice question of that section whose chosen option has its own jump; otherwise by the section's own rule
    // (next section, a chosen section, or "send the form"). Jumps only go forward (the builder refuses anything else), so it ends.
    public static function path(AppForm $form, array $answers): array
    {
        $sections = $form->sections()->with(['questions.options'])->get()->values();
        $index = $sections->pluck('id')->flip();
        $path = [];
        $i = 0;
        $guard = 0;

        while ($i !== null && isset($sections[$i]) && $guard++ <= $sections->count()) {
            $s = $sections[$i];
            $path[] = $s;

            $jump = ['type' => $s->next_type, 'section_id' => $s->next_section_id];
            foreach ($s->questions as $q) {
                if ($q->type !== 'single') {
                    continue;
                }
                $chosen = (array) ($answers[$q->id]['option_ids'] ?? []);
                $opt = $q->options->first(fn ($o) => in_array($o->id, array_map('intval', $chosen), true));
                if ($opt && $opt->goto_type !== 'default') {
                    $jump = ['type' => $opt->goto_type, 'section_id' => $opt->goto_section_id];
                }
            }

            if ($jump['type'] === 'submit') {
                break;
            }
            if ($jump['type'] === 'section' && $jump['section_id'] && isset($index[$jump['section_id']]) && $index[$jump['section_id']] > $i) {
                $i = $index[$jump['section_id']];
            } else {
                $i++;
            }
        }

        return $path;
    }

    // Check the answers for the questions the member reached. Returns [error message|null, rows to save].
    // $answers: question_id => ['option_ids' => [..], 'other_text' => '..' (for an "other" option), 'text' => '..', 'number' => 12]
    public static function check(AppForm $form, array $answers): array
    {
        $rows = [];
        foreach (self::path($form, $answers) as $section) {
            foreach ($section->questions as $q) {
                $a = $answers[$q->id] ?? [];
                $label = mb_substr(strip_tags((string) $q->label), 0, 80);

                if ($q->isChoice()) {
                    $ids = array_values(array_unique(array_map('intval', (array) ($a['option_ids'] ?? []))));
                    $valid = $q->options->pluck('id')->map(fn ($x) => (int) $x)->all();
                    if (array_diff($ids, $valid)) {
                        return ['الجواب غير صحيح في السؤال: ' . $label, []];
                    }
                    if ($q->type === 'single' && count($ids) > 1) {
                        return ['يرجى اختيار جواب واحد فقط في السؤال: ' . $label, []];
                    }
                    if ($q->type === 'multiple' && $q->max_choices && count($ids) > $q->max_choices) {
                        return ['يمكن اختيار ' . $q->max_choices . ' كحد أقصى في السؤال: ' . $label, []];
                    }
                    if ($q->required && !$ids) {
                        return ['هذا السؤال مطلوب: ' . $label, []];
                    }
                    foreach ($ids as $id) {
                        $opt = $q->options->firstWhere('id', $id);
                        $text = $opt && $opt->allows_text ? self::clean($a['other_text'] ?? '', self::TEXT_MAX) : null;
                        $rows[] = ['question_id' => $q->id, 'option_id' => $id, 'text' => $text, 'number' => null];
                    }
                } elseif ($q->type === 'number') {
                    $raw = $a['number'] ?? null;
                    if ($raw === null || $raw === '') {
                        if ($q->required) {
                            return ['هذا السؤال مطلوب: ' . $label, []];
                        }
                        continue;
                    }
                    if (!is_numeric($raw)) {
                        return ['يرجى كتابة رقم في السؤال: ' . $label, []];
                    }
                    $n = (float) $raw;
                    if (($q->min_value !== null && $n < (float) $q->min_value) || ($q->max_value !== null && $n > (float) $q->max_value)) {
                        return ['الرقم خارج الحدود المسموحة في السؤال: ' . $label, []];
                    }
                    $rows[] = ['question_id' => $q->id, 'option_id' => null, 'text' => null, 'number' => $n];
                } else { // text | paragraph
                    $text = self::clean($a['text'] ?? '', $q->type === 'paragraph' ? self::PARAGRAPH_MAX : self::TEXT_MAX);
                    if ($text === null) {
                        if ($q->required) {
                            return ['هذا السؤال مطلوب: ' . $label, []];
                        }
                        continue;
                    }
                    $rows[] = ['question_id' => $q->id, 'option_id' => null, 'text' => $text, 'number' => null];
                }
            }
        }

        return [null, $rows];
    }

    private static function clean($value, int $max): ?string
    {
        $t = trim(strip_tags((string) $value));

        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    // one answer per member per form: a keyed hash, so it also works for anonymous forms without showing who answered
    public static function memberHash(AppForm $form, $memberId): string
    {
        return hash_hmac('sha256', $form->id . '|' . MemberId::normalize($memberId), (string) config('app.key'));
    }

    public static function alreadyAnswered(AppForm $form, $memberId): bool
    {
        return AppFormResponse::where('form_id', $form->id)->where('member_hash', self::memberHash($form, $memberId))->exists();
    }

    // Saves the checked answers. Returns 'ok' or 'duplicate'. The unique key makes a double tap safe.
    public static function save(AppForm $form, $user, array $rows): string
    {
        try {
            DB::transaction(function () use ($form, $user, $rows) {
                $response = AppFormResponse::create([
                    'form_id' => $form->id,
                    'member_hash' => self::memberHash($form, $user->member_id),
                    'app_user_id' => $form->is_anonymous ? null : $user->id,
                    'member_id' => $form->is_anonymous ? null : $user->member_id,
                    'created_at' => now(),
                ]);
                foreach ($rows as $r) {
                    AppFormAnswer::create($r + ['response_id' => $response->id]);
                }
            });
        } catch (QueryException $e) {
            if (self::alreadyAnswered($form, $user->member_id)) {
                return 'duplicate';
            }
            throw $e;
        }

        return 'ok';
    }
}
