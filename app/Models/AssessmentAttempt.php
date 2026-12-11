<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class AssessmentAttempt extends Model
{
    use HasUuids;
    protected $table = 'assessment_attempts';
    protected $guarded = [];
    protected $casts = ['answers'=>'array', 'manual_marks'=>'array', 'result'=>'array', 'finished_at'=>'datetime', 'web_published_at'=>'datetime'];
    public function assessment() { return $this->belongsTo(CurriculumAssessment::class,'assessment_id'); }
    public function publication() { return $this->belongsTo(AssessmentPublish::class, 'assessment_publish_id'); }
}
