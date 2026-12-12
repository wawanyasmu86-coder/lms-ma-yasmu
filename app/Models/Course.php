<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kursus = satu mapel di satu kelas, diampu satu guru. */
class Course extends Model
{
    protected $table = 'courses';
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
    protected $appends = ['name'];

    /** Label tampilan, misalnya "Akidah Akhlak · X-A". */
    public function getNameAttribute(): string
    {
        return trim(($this->subject?->name ?? 'Mapel').' · '.($this->classroom?->name ?? 'Kelas'));
    }

    public function subject() { return $this->belongsTo(Subject::class); }
    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    /** Mapel bawaan kelas: satu-satunya kursus aktif di kelas itu, selain itu mapel default (Akidah Akhlak). */
    public static function defaultSubjectFor(?int $classroomId): ?int
    {
        $subjects = $classroomId ? static::where('classroom_id', $classroomId)->where('active', true)->pluck('subject_id') : collect();
        return $subjects->count() === 1 ? (int) $subjects->first() : Subject::defaultId();
    }

    public static function idFor(?int $subjectId, ?int $classroomId): ?int
    {
        if (!$subjectId || !$classroomId) return null;
        return static::where('subject_id', $subjectId)->where('classroom_id', $classroomId)->value('id');
    }
}
