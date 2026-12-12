<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class LearningSchedule extends Model
{
    use HasUuids;

    protected $table = 'learning_schedules';
    protected $guarded = [];
    protected $casts = ['scheduled_date'=>'date'];

    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function teacher() { return $this->belongsTo(User::class,'teacher_id'); }
    public function module() { return $this->belongsTo(LearningModule::class,'module_id'); }
    public function material() { return $this->belongsTo(Material::class); }
    public function attendanceRecords() { return $this->hasMany(AttendanceRecord::class,'schedule_id'); }
    public function subjectRef() { return $this->belongsTo(Subject::class,'subject_id'); }
    public function course() { return $this->belongsTo(Course::class); }

    protected static function booted(): void
    {
        static::saving(function (LearningSchedule $schedule) {
            if (!Subject::ready()) return;
            if ($schedule->isDirty('module_id') || !$schedule->subject_id) {
                $schedule->subject_id = LearningModule::withTrashed()->find($schedule->module_id)?->subject_id
                    ?? $schedule->subject_id ?? Course::defaultSubjectFor($schedule->classroom_id);
            }
            if ($schedule->isDirty(['classroom_id','subject_id','module_id']) || !$schedule->course_id) {
                $schedule->course_id = Course::idFor($schedule->subject_id, $schedule->classroom_id);
            }
        });
    }
}
