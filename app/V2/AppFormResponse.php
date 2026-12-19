<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class AppFormResponse extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'app_form_responses';
    protected $guarded = ['id'];

    public function answers()
    {
        return $this->hasMany(AppFormAnswer::class, 'response_id');
    }
}
