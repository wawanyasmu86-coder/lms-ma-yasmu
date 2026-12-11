<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ObjectiveIndicator extends Model
{
    use HasUuids;
    protected $table = 'objective_indicators';
    protected $guarded = [];
    protected $casts = ['active'=>'boolean'];
    public function curriculumIndicator() { return $this->belongsTo(CurriculumIndicator::class, 'curriculum_indicator_id'); }
}
