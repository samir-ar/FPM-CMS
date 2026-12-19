<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

// One "Apply For Membership" form sent from the app (a guest, no login).
class MembershipApplication extends Model
{
    protected $table = 'membership_applications';
    protected $guarded = ['id'];
    protected $casts = ['mail_sent' => 'boolean'];

    const STATUSES = ['new' => 'New', 'handled' => 'Handled'];
    const TYPES = ['committed' => 'ملتزم (committed)', 'supporter' => 'مؤيد (supporter)'];
    const GENDERS = ['male' => 'Male', 'female' => 'Female'];

    public function fullName(): string
    {
        return trim($this->first_name . ' ' . $this->father_name . ' ' . $this->last_name);
    }
}
