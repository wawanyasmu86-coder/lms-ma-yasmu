<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CurriculumObjective extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $casts = ['criterion' => 'array', 'active' => 'boolean'];
    public function unit() { return $this->belongsTo(CurriculumUnit::class, 'curriculum_unit_id'); }
    public function indicators() { return $this->hasMany(CurriculumIndicator::class); }
    public function deliveries() { return $this->hasMany(LearningObjective::class, 'curriculum_objective_id'); }
}
