<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolYear extends Model
{
    protected $table = 'school_years';
    protected $guarded = [];
    public function classrooms() { return $this->hasMany(Classroom::class); }
    protected $casts = ['active' => 'boolean'];
}
