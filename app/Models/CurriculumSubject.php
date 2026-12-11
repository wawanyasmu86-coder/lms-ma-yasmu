<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumSubject extends Model
{
    protected $guarded = [];
    public function phase() { return $this->belongsTo(CurriculumPhase::class, 'phase_id'); }
    public function elements() { return $this->hasMany(CurriculumElement::class, 'subject_id'); }
}
