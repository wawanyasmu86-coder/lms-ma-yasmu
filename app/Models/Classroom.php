<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Classroom extends Model
{
    protected $table = 'classrooms';
    protected $guarded = [];
    public function students() { return $this->hasMany(Student::class); }
    public function teacher() { return $this->belongsTo(User::class); }
    public function schoolYear() { return $this->belongsTo(SchoolYear::class); }
    public function courses() { return $this->hasMany(Course::class); }

    protected static function booted(): void
    {
        // Selama menu lama masih mengubah guru pengampu di tingkat kelas, kursus mapel bawaan ikut diselaraskan.
        static::saved(function (Classroom $class) {
            $subjectId = Subject::defaultId();
            if (!$subjectId) return; // belum dimigrasikan atau mapel bawaan tidak ada
            $course = Course::firstOrCreate(['subject_id'=>$subjectId,'classroom_id'=>$class->id],
                ['teacher_id'=>$class->teacher_id,'active'=>true]);
            if (!$course->wasRecentlyCreated && $class->wasChanged('teacher_id')
                && in_array($course->teacher_id, [null, $class->getOriginal('teacher_id')], true)) {
                $course->update(['teacher_id'=>$class->teacher_id]);
            }
        });
    }
}
