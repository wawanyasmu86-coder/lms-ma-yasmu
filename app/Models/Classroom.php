<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Classroom extends Model
{
    protected $table = 'classrooms';
    protected $guarded = [];
    public function students() { return $this->hasMany(Student::class); }
    public function teacher() { return $this->belongsTo(User::class); }
    public function schoolYear() { return $this->belongsTo(SchoolYear::class); }
}
