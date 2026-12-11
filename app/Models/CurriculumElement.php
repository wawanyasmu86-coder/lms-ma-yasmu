<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumElement extends Model
{
    protected $guarded = [];
    public function subject() { return $this->belongsTo(CurriculumSubject::class, 'subject_id'); }
    public function outcomes() { return $this->hasMany(CurriculumOutcome::class, 'element_id'); }
}
