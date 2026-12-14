<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

// One FPM Academy course (2026-12-04). Shown in the app when published; registration follows its dates and seats.
class AcademyCourse extends Model
{
    use SoftDeletes;

    protected $table = 'academy_courses';
    protected $guarded = ['id'];
    protected $casts = [
        'is_published' => 'boolean',
        'registration_opens_at' => 'datetime',
        'registration_closes_at' => 'datetime',
        'seats' => 'integer',
        'registration_paused' => 'boolean',
    ];

    public function formItems()
    {
        return $this->hasMany(AcademyFormItem::class, 'course_id')->orderBy('sort_order')->orderBy('id');
    }

    // what the app asks: the questions not hidden in the CMS
    public function activeFormItems()
    {
        return $this->formItems()->where('is_active', true);
    }

    public function registrations()
    {
        return $this->hasMany(AcademyRegistration::class, 'course_id');
    }

    /** [{label, value}] the extra information lines the CMS added (shown on the course screen). */
    public function infoLines(): array
    {
        return array_values(array_filter((array) json_decode((string) $this->info_json, true), fn ($l) => is_array($l) && trim((string) ($l['label'] ?? '')) !== ''));
    }

    // open | upcoming | closed | full
    public function state(?int $registered = null): string
    {
        $now = now();
        if ($this->registration_paused) {
            return 'upcoming'; // dates not decided yet: shown, but nobody can register
        }
        if ($this->registration_opens_at && $now->lt($this->registration_opens_at)) {
            return 'upcoming';
        }
        if ($this->registration_closes_at && $now->gt($this->registration_closes_at)) {
            return 'closed';
        }
        if ($this->seats !== null && ($registered ?? $this->registrations()->count()) >= $this->seats) {
            return 'full';
        }

        return 'open';
    }

    public function stateMessage(string $state): ?string
    {
        switch ($state) {
            case 'upcoming':
                if ($this->registration_paused) {
                    return 'سيتم تحديد موعد التسجيل لاحقاً';
                }

                return 'يبدأ التسجيل بتاريخ ' . $this->registration_opens_at->format('Y-m-d H:i');
            case 'closed':
                return 'انتهى التسجيل في هذه الدورة';
            case 'full':
                return 'اكتمل العدد في هذه الدورة';
        }

        return null;
    }

    public function visibleTo(bool $isMember): bool
    {
        return $isMember || $this->audience !== 'members';
    }
}
