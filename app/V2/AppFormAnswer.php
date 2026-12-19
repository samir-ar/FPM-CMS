<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class AppFormAnswer extends Model
{
    public $timestamps = false;
    protected $table = 'app_form_answers';
    protected $guarded = ['id'];
}
