<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Curriculum extends Model
{
    protected $guarded = [];
    protected $casts = ['approved_at' => 'datetime'];

    public function phases() { return $this->hasMany(CurriculumPhase::class); }
    public function approvals() { return $this->hasMany(CurriculumApproval::class); }
}
