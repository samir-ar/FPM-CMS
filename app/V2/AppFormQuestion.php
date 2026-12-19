<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class AppFormQuestion extends Model
{
    public $timestamps = false;
    protected $table = 'app_form_questions';
    protected $guarded = ['id'];
    protected $casts = ['required' => 'boolean'];

    public function options()
    {
        return $this->hasMany(AppFormOption::class, 'question_id')->orderBy('position');
    }

    public function isChoice(): bool
    {
        return in_array($this->type, ['single', 'multiple'], true);
    }
}
