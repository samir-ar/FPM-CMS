<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

// One extra question of a course's registration form, added in the CMS (the member's own details are filled in by the
// app and the server, they are not questions).
class AcademyFormItem extends Model
{
    protected $table = 'academy_form_items';
    protected $guarded = ['id'];
    protected $casts = ['required' => 'boolean', 'is_active' => 'boolean'];

    const INPUTS = ['text' => 'Short text', 'textarea' => 'Long text', 'dropdown' => 'Pick from a list', 'file' => 'File upload (PDF, Word or picture)'];

    public function optionList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->options) ?: [])));
    }

    public function toApi(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'hint' => $this->hint,
            'input' => $this->input,
            'required' => (bool) $this->required,
            'options' => $this->input === 'dropdown' ? $this->optionList() : null,
        ];
    }
}
