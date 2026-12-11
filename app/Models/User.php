<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['active' => 'boolean', 'password' => 'hashed'];

    public function student() { return $this->hasOne(Student::class); }
}
