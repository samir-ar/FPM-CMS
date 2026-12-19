<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

// A form the owner built in the CMS (Forms page) and members answer in the app.
class AppForm extends Model
{
    protected $table = 'app_forms';
    protected $guarded = ['id'];
    protected $casts = ['is_published' => 'boolean', 'is_anonymous' => 'boolean', 'closes_at' => 'datetime'];

    const TYPES = [
        'single' => 'Choose one answer',
        'multiple' => 'Choose several answers',
        'text' => 'Short text',
        'paragraph' => 'Paragraph',
        'number' => 'Number',
    ];

    public function sections()
    {
        return $this->hasMany(AppFormSection::class, 'form_id')->orderBy('position');
    }

    public function questions()
    {
        return $this->hasMany(AppFormQuestion::class, 'form_id')->orderBy('position');
    }

    public function responses()
    {
        return $this->hasMany(AppFormResponse::class, 'form_id');
    }

    public function groupIds(): array
    {
        return \DB::table('app_form_groups')->where('form_id', $this->id)->pluck('group_id')->all();
    }

    public function isOpen(): bool
    {
        return $this->is_published && (!$this->closes_at || $this->closes_at->isFuture());
    }

    // may this signed-in member (with these group ids) see and answer the form?
    public function visibleTo(array $memberGroupIds): bool
    {
        if ($this->audience !== 'groups') {
            return true;
        }

        return (bool) array_intersect($this->groupIds(), array_map('intval', $memberGroupIds));
    }
}
