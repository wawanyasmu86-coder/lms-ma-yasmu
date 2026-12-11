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
}
