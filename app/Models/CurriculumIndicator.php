<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CurriculumIndicator extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
    public function objective() { return $this->belongsTo(CurriculumObjective::class, 'curriculum_objective_id'); }
    public function deliveries() { return $this->hasMany(ObjectiveIndicator::class, 'curriculum_indicator_id'); }
}
