<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumOutcome extends Model
{
    protected $guarded = [];
    protected $casts = ['verified_at' => 'datetime'];
    public function element() { return $this->belongsTo(CurriculumElement::class, 'element_id'); }
    public function units() { return $this->hasMany(CurriculumUnit::class, 'outcome_id'); }
}
