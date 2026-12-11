<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class AttendanceRecord extends Model
{
    use HasUuids;

    protected $table = 'attendance_records';
    protected $guarded = [];
    protected $casts = ['checked_in_at'=>'datetime','latitude'=>'float','longitude'=>'float'];

    public function schedule() { return $this->belongsTo(LearningSchedule::class,'schedule_id'); }
    public function student() { return $this->belongsTo(Student::class); }
}
