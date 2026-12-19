<?php

namespace App\Support;

use App\V2\AppForm;
use App\V2\AppFormOption;
use App\V2\AppFormQuestion;
use App\V2\AppFormSection;
use Illuminate\Support\Facades\DB;

// Saves the structure (sections, questions, options, jumps) the CMS builder sends as JSON. Refuses anything the app could not
// run: a jump must go FORWARD to a later section (so a form can never loop), choice questions need options, and so on.
class FormBuilder
{
    // returns a list of problems in plain English (empty = fine)
    public static function problems(array $data): array
    {
        $p = [];
        $sections = $data['sections'] ?? null;
        if (!is_array($sections) || !$sections) {
            return ['Add at least one section with a question.'];
        }
        $position = [];
        foreach (array_values($sections) as $i => $s) {
            $position[(string) ($s['key'] ?? ('s' . $i))] = $i;
        }

        $questions = 0;
        foreach (array_values($sections) as $i => $s) {
            $sn = 'Section ' . ($i + 1);
            $next = $s['next_type'] ?? 'next';
            if (!in_array($next, ['next', 'section', 'submit'], true)) {
                $p[] = $sn . ': unknown "after this section" rule.';
            }
            if ($next === 'section' && !self::forward($position, $s['next_key'] ?? null, $i)) {
                $p[] = $sn . ': "go to section" must point to a LATER section.';
            }
            foreach (array_values($s['questions'] ?? []) as $j => $q) {
                $questions++;
                $qn = $sn . ', question ' . ($j + 1);
                $type = $q['type'] ?? '';
                if (!isset(AppForm::TYPES[$type])) {
                    $p[] = $qn . ': unknown question type.';
                    continue;
                }
                if (trim((string) ($q['label'] ?? '')) === '') {
                    $p[] = $qn . ': write the question.';
                }
                if (in_array($type, ['single', 'multiple'], true)) {
                    $opts = array_values($q['options'] ?? []);
                    $named = array_filter($opts, fn ($o) => trim((string) ($o['label'] ?? '')) !== '');
                    if (count($named) !== count($opts) || !$opts) {
                        $p[] = $qn . ': every answer needs a text, and there must be at least one answer.';
                    }
                    if ($type === 'multiple' && !empty($q['max_choices']) && (int) $q['max_choices'] > count($opts)) {
                        $p[] = $qn . ': "at most" is bigger than the number of answers.';
                    }
                    foreach ($opts as $o) {
                        if (($o['goto_type'] ?? 'default') === 'section' && !self::forward($position, $o['goto_key'] ?? null, $i)) {
                            $p[] = $qn . ': an answer jumps to a section that is not LATER than this one.';
                        }
                        if ($type === 'multiple' && ($o['goto_type'] ?? 'default') !== 'default') {
                            $p[] = $qn . ': jumps work only on "choose one answer" questions.';
                        }
                    }
                }
                if ($type === 'number' && isset($q['min']) && isset($q['max']) && $q['min'] !== '' && $q['max'] !== '' && (float) $q['min'] > (float) $q['max']) {
                    $p[] = $qn . ': the minimum is bigger than the maximum.';
                }
            }
        }
        if ($questions === 0) {
            $p[] = 'Add at least one question.';
        }

        return array_values(array_unique($p));
    }

    private static function forward(array $position, $key, int $from): bool
    {
        return $key !== null && isset($position[(string) $key]) && $position[(string) $key] > $from;
    }

    // Replaces the whole structure of a form that has no answers yet.
    public static function save(AppForm $form, array $data): void
    {
        DB::transaction(function () use ($form, $data) {
            $qIds = AppFormQuestion::where('form_id', $form->id)->pluck('id');
            AppFormOption::whereIn('question_id', $qIds)->delete();
            AppFormQuestion::where('form_id', $form->id)->delete();
            AppFormSection::where('form_id', $form->id)->delete();

            $ids = [];
            $sections = array_values($data['sections']);
            foreach ($sections as $i => $s) {
                $row = AppFormSection::create([
                    'form_id' => $form->id, 'position' => $i + 1,
                    'title' => self::t($s['title'] ?? null, 191), 'description' => self::t($s['description'] ?? null, 2000),
                    'next_type' => 'next',
                ]);
                $ids[(string) ($s['key'] ?? ('s' . $i))] = $row->id;
                $sections[$i]['_id'] = $row->id;
            }

            $pos = 0;
            foreach ($sections as $i => $s) {
                $next = $s['next_type'] ?? 'next';
                AppFormSection::whereKey($s['_id'])->update([
                    'next_type' => $next,
                    'next_section_id' => $next === 'section' ? ($ids[(string) ($s['next_key'] ?? '')] ?? null) : null,
                ]);
                foreach (array_values($s['questions'] ?? []) as $q) {
                    $type = $q['type'];
                    $question = AppFormQuestion::create([
                        'form_id' => $form->id, 'section_id' => $s['_id'], 'position' => ++$pos, 'type' => $type,
                        'label' => self::t($q['label'], 2000), 'help' => self::t($q['help'] ?? null, 2000),
                        'required' => !empty($q['required']),
                        'max_choices' => $type === 'multiple' && !empty($q['max_choices']) ? (int) $q['max_choices'] : null,
                        'min_value' => $type === 'number' && isset($q['min']) && $q['min'] !== '' ? (float) $q['min'] : null,
                        'max_value' => $type === 'number' && isset($q['max']) && $q['max'] !== '' ? (float) $q['max'] : null,
                    ]);
                    if (in_array($type, ['single', 'multiple'], true)) {
                        foreach (array_values($q['options'] ?? []) as $k => $o) {
                            $goto = $type === 'single' ? ($o['goto_type'] ?? 'default') : 'default';
                            AppFormOption::create([
                                'question_id' => $question->id, 'position' => $k + 1, 'label' => self::t($o['label'], 500),
                                'allows_text' => !empty($o['allows_text']),
                                'goto_type' => in_array($goto, ['section', 'submit'], true) ? $goto : 'default',
                                'goto_section_id' => $goto === 'section' ? ($ids[(string) ($o['goto_key'] ?? '')] ?? null) : null,
                            ]);
                        }
                    }
                }
            }
        });
    }

    private static function t($v, int $max): ?string
    {
        $t = trim(strip_tags((string) $v));

        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    // the structure in the shape the builder page loads (keys s0, s1, ... in order)
    public static function toBuilder(AppForm $form): array
    {
        $sections = $form->sections()->with('questions.options')->get()->values();
        $key = $sections->pluck('id')->mapWithKeys(fn ($id, $i) => [$id => 's' . $i]);

        return ['sections' => $sections->map(fn ($s, $i) => [
            'key' => 's' . $i,
            'title' => $s->title, 'description' => $s->description,
            'next_type' => $s->next_type, 'next_key' => $s->next_section_id ? ($key[$s->next_section_id] ?? null) : null,
            'questions' => $s->questions->map(fn ($q) => [
                'type' => $q->type, 'label' => $q->label, 'help' => $q->help, 'required' => (bool) $q->required,
                'max_choices' => $q->max_choices, 'min' => $q->min_value, 'max' => $q->max_value,
                'options' => $q->options->map(fn ($o) => [
                    'label' => $o->label, 'allows_text' => (bool) $o->allows_text, 'goto_type' => $o->goto_type,
                    'goto_key' => $o->goto_section_id ? ($key[$o->goto_section_id] ?? null) : null,
                ])->values()->all(),
            ])->values()->all(),
        ])->values()->all()];
    }
}
