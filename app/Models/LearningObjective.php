<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class LearningObjective extends Model
{
    use HasUuids;
    protected $table = 'learning_objectives';
    protected $guarded = [];
    protected $casts = ['criterion'=>'array', 'active'=>'boolean'];
    public function material() { return $this->belongsTo(Material::class); }
    public function indicators() { return $this->hasMany(ObjectiveIndicator::class,'objective_id'); }
    public function curriculumObjective() { return $this->belongsTo(CurriculumObjective::class, 'curriculum_objective_id'); }
}
