<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumUnit extends Model
{
    protected $guarded = [];
    protected $casts = ['semester' => 'integer'];
    public function outcome() { return $this->belongsTo(CurriculumOutcome::class, 'outcome_id'); }
    public function objectives() { return $this->hasMany(CurriculumObjective::class); }
    public function materials() { return $this->belongsToMany(Material::class, 'curriculum_unit_materials')
        ->withPivot(['mapping_status', 'mapping_note'])->withTimestamps(); }
}
