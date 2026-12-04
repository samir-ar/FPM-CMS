<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

// One registration to an FPM Academy course, by a member or a guest who confirmed his phone.
class AcademyRegistration extends Model
{
    protected $table = 'academy_registrations';
    protected $guarded = ['id'];
    protected $casts = ['is_guest' => 'boolean'];

    public function course()
    {
        return $this->belongsTo(AcademyCourse::class, 'course_id')->withTrashed();
    }

    public function answers(): array
    {
        return (array) json_decode((string) $this->answers_json, true);
    }

    public function files(): array
    {
        return (array) json_decode((string) $this->files_json, true);
    }
}
