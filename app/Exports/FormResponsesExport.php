<?php

namespace App\Exports;

use App\V2\AppForm;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

// One row per answer sheet, one column per question. An anonymous form has no member columns at all.
class FormResponsesExport implements FromArray, ShouldAutoSize, WithTitle
{
    private AppForm $form;

    public function __construct(AppForm $form)
    {
        $this->form = $form;
    }

    public function title(): string
    {
        return 'Answers';
    }

    public function array(): array
    {
        $form = $this->form;
        $questions = $form->questions()->with('options')->get();
        $anonymous = (bool) $form->is_anonymous;

        $head = ['#', 'Date'];
        if (!$anonymous) {
            array_push($head, 'Member id', 'Name');
        }
        foreach ($questions as $q) {
            $head[] = mb_substr(strip_tags($q->label), 0, 120);
        }

        $names = [];
        if (!$anonymous) {
            $names = \DB::table('app_users')->whereIn('id', $form->responses()->pluck('app_user_id'))->pluck('name', 'id')->all();
        }

        $rows = [$head];
        foreach ($form->responses()->with('answers')->orderBy('id')->get() as $n => $r) {
            $byQ = $r->answers->groupBy('question_id');
            $line = [$n + 1, (string) $r->created_at];
            if (!$anonymous) {
                array_push($line, $r->member_id, $names[$r->app_user_id] ?? '');
            }
            foreach ($questions as $q) {
                $parts = [];
                foreach ($byQ[$q->id] ?? [] as $a) {
                    if ($a->option_id) {
                        $label = optional($q->options->firstWhere('id', $a->option_id))->label;
                        $parts[] = $a->text ? $label . ': ' . $a->text : $label;
                    } elseif ($a->number !== null) {
                        $n = (float) $a->number;
                        $parts[] = $n == floor($n) ? (int) $n : $n;
                    } else {
                        $parts[] = $a->text;
                    }
                }
                $line[] = count($parts) === 1 ? $parts[0] : implode(' | ', $parts);
            }
            $rows[] = $line;
        }

        return $rows;
    }
}
