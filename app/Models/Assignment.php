<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

class Assignment extends Model
{
    use HasUuids;
    use SoftDeletes;
    protected $table = 'assignments';
    protected $guarded = [];
    public function material() { return $this->belongsTo(Material::class); }
    protected $casts = ['published' => 'boolean'];
    public function course() { return $this->belongsTo(Course::class); }

    protected static function booted(): void
    {
        static::saving(function (Assignment $assignment) {
            if (!Subject::ready()) return;
            if ($assignment->course_id && !$assignment->isDirty(['classroom_id','material_id'])) return;
            $subjectId = Material::withTrashed()->with(['module'=>fn ($q)=>$q->withTrashed()])
                ->find($assignment->material_id)?->module?->subject_id ?? Subject::defaultId();
            $assignment->course_id = Course::idFor($subjectId, $assignment->classroom_id);
        });
    }
}
