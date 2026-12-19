<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class AppFormSection extends Model
{
    public $timestamps = false;
    protected $table = 'app_form_sections';
    protected $guarded = ['id'];

    public function questions()
    {
        return $this->hasMany(AppFormQuestion::class, 'section_id')->orderBy('position');
    }
}
