<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class AppFormOption extends Model
{
    public $timestamps = false;
    protected $table = 'app_form_options';
    protected $guarded = ['id'];
    protected $casts = ['allows_text' => 'boolean'];
}
