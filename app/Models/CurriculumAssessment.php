<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CurriculumAssessment extends Model
{
    use HasUuids;
    protected $table = 'curriculum_assessments';
    protected $guarded = [];
    protected $casts = ['definition'=>'array', 'published_at'=>'datetime', 'archived_at'=>'datetime'];
    public function publications() { return $this->hasMany(AssessmentPublish::class, 'assessment_id'); }
    public function author() { return $this->belongsTo(User::class, 'author_id'); }
    public function course() { return $this->belongsTo(Course::class); }

    protected static function booted(): void
    {
        static::saving(function (CurriculumAssessment $assessment) {
            if (!Subject::ready()) return;
            if ($assessment->course_id && !$assessment->isDirty(['classroom_id','material_id'])) return;
            $subjectId = Material::withTrashed()->with(['module'=>fn ($q)=>$q->withTrashed()])
                ->find($assessment->material_id)?->module?->subject_id ?? Subject::defaultId();
            $assessment->course_id = Course::idFor($subjectId, $assessment->classroom_id);
        });
    }
}
