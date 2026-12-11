<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Answer extends Model
{
    use HasUuids;
    protected $table = 'answers';
    protected $guarded = [];
    protected $casts = ['correct' => 'boolean'];
}
