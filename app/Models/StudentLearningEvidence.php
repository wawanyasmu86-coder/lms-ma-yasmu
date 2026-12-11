<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class StudentLearningEvidence extends Model
{
    use HasUuids;

    protected $table = 'student_learning_evidence';
    protected $guarded = [];
    protected $casts = ['value' => 'array', 'observed_at' => 'datetime'];

    public function student() { return $this->belongsTo(Student::class); }
    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function recordedBy() { return $this->belongsTo(User::class, 'recorded_by'); }
    public function assessmentAttempt() { return $this->belongsTo(AssessmentAttempt::class, 'source_assessment_attempt_id'); }
    public function profile() { return $this->belongsTo(NoncognitiveProfile::class, 'source_profile_id'); }
}
