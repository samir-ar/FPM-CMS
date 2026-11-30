<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class CouncilMeetingAttendance extends Model
{
    protected $table = 'council_meeting_attendance';

    protected $fillable = ['meeting_id', 'member_id', 'weight', 'checked_in_at', 'added_by_admin_id', 'scanned_by_app_user_id'];

    protected $casts = ['checked_in_at' => 'datetime'];

    // Marking a member present (scan or by hand) ticks "Can vote" on the council roster; cancelling the attendance
    // unticks it. An admin can still change the tick by hand on the roster page. These run only when a row is created
    // or deleted through this model, not through a query-builder delete.
    protected static function booted()
    {
        static::created(function (self $attendance) {
            CouncilRosterMember::where('member_id', $attendance->member_id)->update(['can_vote' => true]);
        });
        static::deleted(function (self $attendance) {
            CouncilRosterMember::where('member_id', $attendance->member_id)->update(['can_vote' => false]);
        });
    }

    public function meeting()
    {
        return $this->belongsTo(CouncilMeeting::class, 'meeting_id');
    }
}
