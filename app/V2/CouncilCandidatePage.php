<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

// A candidate's page on the candidates screen (see the migration of council_candidate_pages).
class CouncilCandidatePage extends Model
{
    protected $fillable = ['poll_id', 'member_id', 'screen_order', 'content'];
}
