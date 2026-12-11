<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumPhase extends Model
{
    protected $guarded = [];
    public function curriculum() { return $this->belongsTo(Curriculum::class); }
    public function subjects() { return $this->hasMany(CurriculumSubject::class, 'phase_id'); }
}
