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
}
