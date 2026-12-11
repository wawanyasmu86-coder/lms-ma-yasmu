<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class AssessmentPublish extends Model
{
    protected $table = 'assessment_publish';
    protected $guarded = [];
    protected $casts = ['publish_date' => 'datetime', 'due_date' => 'datetime', 'auto_score' => 'boolean'];

    public function assessment() { return $this->belongsTo(CurriculumAssessment::class, 'assessment_id'); }
    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }
    public function classroom() { return $this->belongsTo(Classroom::class, 'class_id'); }
    public function student() { return $this->belongsTo(Student::class, 'student_id'); }
    public function views() { return $this->hasMany(AssessmentPublicationView::class, 'assessment_publish_id'); }
    public function attempts() { return $this->hasMany(AssessmentAttempt::class, 'assessment_publish_id'); }

    public function scopeForStudent(Builder $query, Student $student): Builder
    {
        return $query->where('class_id', $student->classroom_id)
            ->where(fn ($q) => $q->whereNull('student_id')->orWhere('student_id', $student->id));
    }

    public static function synchronizeStatuses(): void
    {
        $now = now();
        static::query()->where('status', 'published')->where('publish_date', '<=', $now)
            ->update(['status' => 'active', 'updated_at' => $now]);
        static::query()->whereIn('status', ['published', 'active'])->whereNotNull('due_date')
            ->where('due_date', '<=', $now)->update(['status' => 'closed', 'updated_at' => $now]);
    }

    public static function availableForStudent(Student $student): Builder
    {
        return static::query()->forStudent($student)
            ->whereIn('status', ['published', 'active'])->where('publish_date', '<=', now())
            ->where(fn ($query) => $query->whereNull('due_date')->orWhere('due_date', '>', now()));
    }
}
